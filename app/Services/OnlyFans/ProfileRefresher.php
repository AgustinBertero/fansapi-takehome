<?php

namespace App\Services\OnlyFans;

use App\Exceptions\Upstream\InvalidProfileResponseException;
use App\Exceptions\Upstream\PermanentUpstreamException;
use App\Exceptions\Upstream\RateLimitedException;
use App\Exceptions\Upstream\TransientUpstreamException;
use App\Models\Profile;
use App\Models\ProfileRefreshAttempt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProfileRefresher
{
    public function __construct(
        private readonly OnlyFansClient $client,
        private readonly ProfileResponseNormalizer $normalizer,
    ) {}

    /**
     * Execute one upstream refresh attempt and persist the outcome.
     *
     * Accepted writes are guarded by revision inside a row lock, so concurrent or late
     * responses cannot overwrite newer data. Failures only update attempt metadata/events;
     * the last accepted likes/revision/payload and last_success_at are never touched.
     */
    public function refresh(string $username, string $jobId, int $attempt, int $queuedAt): RefreshAttemptResult
    {
        $profile = Profile::createOrFirst(
            ['username' => $username],
            ['likes' => null, 'revision' => null],
        );

        $startedAt = now();
        $startNs = hrtime(true);

        try {
            $payload = $this->client->fetch($username);
            $data = $this->normalizer->normalize($username, $payload);
        } catch (RateLimitedException|TransientUpstreamException|PermanentUpstreamException|InvalidProfileResponseException $e) {
            $outcome = match (true) {
                $e instanceof RateLimitedException => 'rate_limited',
                $e instanceof TransientUpstreamException => 'transient_failure',
                $e instanceof InvalidProfileResponseException => 'invalid_response',
                default => 'permanent_failure',
            };
            $httpStatus = $e->httpStatus ?? null;
            $error = Str::limit($e->getMessage(), 500);
            $retryable = in_array($outcome, ['rate_limited', 'transient_failure'], true);
            $durationMs = $this->durationMs($startNs);

            DB::transaction(function () use ($profile, $username, $jobId, $attempt, $startedAt, $queuedAt, $durationMs, $outcome, $httpStatus, $error) {
                $fresh = Profile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
                $fresh->update([
                    'last_attempt_at' => $startedAt,
                    'last_attempt_status' => $outcome,
                    'last_attempt_error' => $error,
                    'failure_count' => $fresh->failure_count + 1,
                ]);

                ProfileRefreshAttempt::create([
                    'profile_id' => $fresh->id,
                    'username' => $username,
                    'job_id' => $jobId,
                    'attempt' => $attempt,
                    'outcome' => $outcome,
                    'http_status' => $httpStatus,
                    'incoming_revision' => null,
                    'incoming_likes' => null,
                    'error' => $error,
                    'duration_ms' => $durationMs,
                    'wait_seconds' => max(0, $startedAt->timestamp - $queuedAt),
                    'created_at' => $startedAt,
                ]);
            });

            $context = [
                'profile_id' => $profile->id,
                'account' => $username,
                'job_id' => $jobId,
                'attempt' => $attempt,
                'outcome' => $outcome,
                'http_status' => $httpStatus,
                'error' => $error,
                'duration_ms' => $durationMs,
                'wait_seconds' => max(0, $startedAt->timestamp - $queuedAt),
            ];
            Log::warning('profile.refresh.attempt', $context);

            return RefreshAttemptResult::failure(
                outcome: $outcome,
                retryable: $retryable,
                retryAfter: $e instanceof RateLimitedException ? $e->retryAfter : null,
                httpStatus: $httpStatus,
                error: $error,
            );
        }

        $durationMs = $this->durationMs($startNs);

        [$result, $context] = DB::transaction(function () use ($profile, $username, $data, $jobId, $attempt, $startedAt, $queuedAt, $durationMs) {
            $fresh = Profile::whereKey($profile->id)->lockForUpdate()->firstOrFail();

            $outcome = 'success';
            $accepted = true;

            if ($fresh->revision !== null && $data->revision < $fresh->revision) {
                $outcome = 'stale';
                $accepted = false;
            } elseif ($fresh->revision !== null && $data->revision === $fresh->revision) {
                $outcome = 'duplicate';
                $accepted = false;
            }

            if ($accepted) {
                $fresh->update([
                    'upstream_id' => $data->upstreamId,
                    'name' => $data->name,
                    'display_name' => $data->displayName,
                    'avatar_url' => $data->avatarUrl,
                    'about' => $data->about,
                    'likes' => $data->likes,
                    'revision' => $data->revision,
                    'payload' => $data->payload,
                    'last_attempt_at' => $startedAt,
                    'last_attempt_status' => 'success',
                    'last_attempt_error' => null,
                    'last_success_at' => $startedAt,
                    'failure_count' => 0,
                    'next_refresh_at' => $fresh->nextRefreshAtFrom($startedAt, $data->likes),
                ]);
            } else {
                $fresh->update([
                    'last_attempt_at' => $startedAt,
                    'last_attempt_status' => $outcome,
                    'last_attempt_error' => null,
                    'next_refresh_at' => $fresh->nextRefreshAtFrom($startedAt, $fresh->likes),
                ]);
            }

            ProfileRefreshAttempt::create([
                'profile_id' => $fresh->id,
                'username' => $username,
                'job_id' => $jobId,
                'attempt' => $attempt,
                'outcome' => $outcome,
                'http_status' => 200,
                'incoming_revision' => $data->revision,
                'incoming_likes' => $data->likes,
                'error' => null,
                'duration_ms' => $durationMs,
                'wait_seconds' => max(0, $startedAt->timestamp - $queuedAt),
                'created_at' => $startedAt,
            ]);

            $result = $accepted
                ? RefreshAttemptResult::success($data->revision, $data->likes)
                : RefreshAttemptResult::ignored($outcome, $data->revision, $data->likes);

            $context = [
                'profile_id' => $fresh->id,
                'account' => $username,
                'job_id' => $jobId,
                'attempt' => $attempt,
                'outcome' => $outcome,
                'http_status' => 200,
                'incoming_revision' => $data->revision,
                'incoming_likes' => $data->likes,
                'stored_revision' => $fresh->revision,
                'stored_likes' => $fresh->likes,
                'duration_ms' => $durationMs,
                'wait_seconds' => max(0, $startedAt->timestamp - $queuedAt),
            ];

            return [$result, $context];
        });

        Log::info('profile.refresh.attempt', $context);

        return $result;
    }

    public function scheduleNextRefreshAfterFailure(string $username): void
    {
        DB::transaction(function () use ($username) {
            $profile = Profile::where('username', $username)->lockForUpdate()->first();
            if ($profile) {
                $profile->update([
                    'next_refresh_at' => $profile->nextRefreshAtFrom(now(), $profile->likes),
                ]);
            }
        });
    }

    private function durationMs(int $startNs): int
    {
        return max(0, (int) round((hrtime(true) - $startNs) / 1_000_000));
    }
}

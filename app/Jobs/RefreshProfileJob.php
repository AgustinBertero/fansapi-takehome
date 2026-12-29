<?php

namespace App\Jobs;

use App\Models\Profile;
use App\Services\OnlyFans\ProfileRefresher;
use App\Services\OnlyFans\RefreshRetryPolicy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class RefreshProfileJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public string $username;

    public string $jobId;

    public int $queuedAt;

    public int $timeout = 25;

    public bool $failOnTimeout = true;

    public function __construct(string $username, ?string $jobId = null, ?int $queuedAt = null)
    {
        $this->username = $username;
        $this->jobId = $jobId ?: (string) Str::uuid();
        $this->queuedAt = $queuedAt ?: now()->getTimestamp();
    }

    public function tries(): int
    {
        return max(1, (int) config('refresh.retry.max_attempts', 5));
    }

    public function uniqueId(): string
    {
        return 'profile-refresh:'.$this->username;
    }

    public function uniqueFor(): int
    {
        return (int) config('refresh.job.unique_for_seconds', 3600);
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('profile-refresh:'.$this->username))
                ->expireAfter((int) config('refresh.job.overlap_expires_seconds', 60))
                ->releaseAfter((int) config('refresh.job.overlap_release_seconds', 5)),
        ];
    }

    public function handle(ProfileRefresher $refresher, RefreshRetryPolicy $policy): void
    {
        $attempt = max(1, (int) $this->attempts());
        $result = $refresher->refresh($this->username, $this->jobId, $attempt, $this->queuedAt);

        $context = [
            'profile_id' => Profile::where('username', $this->username)->value('id'),
            'account' => $this->username,
            'job_id' => $this->jobId,
            'attempt' => $attempt,
            'max_attempts' => $this->tries(),
            'outcome' => $result->outcome,
            'http_status' => $result->httpStatus,
        ];

        if ($result->isSuccessful() || $result->isIgnored()) {
            Log::info('profile.refresh.completed', $context);

            return;
        }

        if ($result->retryable && $attempt < $this->tries()) {
            $delay = $policy->delayFor($result->outcome, $attempt, $result->retryAfter);
            Log::warning('profile.refresh.released', $context + ['delay_seconds' => $delay]);
            $this->release($delay);

            return;
        }

        $refresher->scheduleNextRefreshAfterFailure($this->username);
        Log::error('profile.refresh.failed', $context + [
            'retryable' => $result->retryable,
            'retries_exhausted' => $result->retryable,
            'error' => $result->error,
        ]);

        if ($this->job) {
            $this->fail(new RuntimeException(
                "Profile refresh failed after attempt {$attempt} ({$result->outcome}) for {$this->username}"
            ));
        }
    }
}

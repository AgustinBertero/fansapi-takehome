<?php

namespace Tests\Feature;

use App\Exceptions\Upstream\InvalidProfileResponseException;
use App\Exceptions\Upstream\PermanentUpstreamException;
use App\Exceptions\Upstream\RateLimitedException;
use App\Exceptions\Upstream\TransientUpstreamException;
use App\Models\Profile;
use App\Models\ProfileRefreshAttempt;
use App\Services\OnlyFans\OnlyFansClient;
use App\Services\OnlyFans\ProfileRefresher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeOnlyFansClient;
use Tests\TestCase;

class FailedRequestProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_requests_never_erase_last_valid_data_or_count_as_success(): void
    {
        $cases = [
            [new RateLimitedException('HTTP 429 rate limited', null), 'rate_limited', true, 429],
            [new TransientUpstreamException('HTTP 500 empty body', 500), 'transient_failure', true, 500],
            [new PermanentUpstreamException('HTTP 404 not found', 404), 'permanent_failure', false, 404],
            [new InvalidProfileResponseException('Malformed JSON'), 'invalid_response', false, null],
        ];

        foreach ($cases as [$exception, $expectedOutcome, $expectedRetryable, $expectedStatus]) {
            $oldSuccess = now()->subHours(2)->startOfSecond();
            $oldPayload = ['username' => 'madison420ivy', 'likes' => 120000, 'revision' => 10];
            $profile = Profile::create([
                'username' => 'madison420ivy',
                'name' => 'Madison Ivy',
                'likes' => 120000,
                'revision' => 10,
                'payload' => $oldPayload,
                'last_success_at' => $oldSuccess,
                'failure_count' => 0,
            ]);

            $this->app->instance(OnlyFansClient::class, new FakeOnlyFansClient([$exception]));
            $result = $this->app->make(ProfileRefresher::class)->refresh('madison420ivy', 'job-fail', 1, now()->timestamp);

            $fresh = $profile->fresh();
            $this->assertSame($expectedOutcome, $result->outcome);
            $this->assertFalse($result->accepted);
            $this->assertSame($expectedRetryable, $result->retryable);
            $this->assertSame($expectedStatus, $result->httpStatus);

            $this->assertSame(120000, $fresh->likes, 'Stored likes must be preserved');
            $this->assertSame(10, $fresh->revision, 'Stored revision must be preserved');
            $this->assertSame($oldPayload, $fresh->payload, 'Stored payload must be preserved');
            $this->assertSame('Madison Ivy', $fresh->name);
            $this->assertTrue($fresh->last_success_at->equalTo($oldSuccess), 'last_success_at must not move on failure');
            $this->assertSame($expectedOutcome, $fresh->last_attempt_status);
            $this->assertNotNull($fresh->last_attempt_error);
            $this->assertSame(1, $fresh->failure_count);

            $attempt = ProfileRefreshAttempt::where('job_id', 'job-fail')->firstOrFail();
            $this->assertSame($expectedOutcome, $attempt->outcome);
            $this->assertSame($expectedStatus, $attempt->http_status);
            $this->assertNotNull($attempt->error);
            $this->assertNotSame('success', $attempt->outcome);

            ProfileRefreshAttempt::query()->delete();
            Profile::query()->delete();
        }
    }
}

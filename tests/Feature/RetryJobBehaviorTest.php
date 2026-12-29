<?php

namespace Tests\Feature;

use App\Exceptions\Upstream\InvalidProfileResponseException;
use App\Exceptions\Upstream\RateLimitedException;
use App\Exceptions\Upstream\TransientUpstreamException;
use App\Jobs\RefreshProfileJob;
use App\Models\Profile;
use App\Services\OnlyFans\OnlyFansClient;
use App\Services\OnlyFans\ProfileRefresher;
use App\Services\OnlyFans\RefreshRetryPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Support\FakeOnlyFansClient;
use Tests\TestCase;

class RetryJobBehaviorTest extends TestCase
{
    use RefreshDatabase;

    private function seedProfile(): Profile
    {
        return Profile::create([
            'username' => 'madison420ivy',
            'likes' => 120000,
            'revision' => 10,
            'payload' => ['username' => 'madison420ivy', 'likes' => 120000, 'revision' => 10],
            'last_success_at' => now()->subDay(),
            'next_refresh_at' => now()->subHour(),
            'failure_count' => 0,
        ]);
    }

    private function runJob(int $attempt, \Throwable $upstreamResponse, array $config = []): RefreshProfileJob
    {
        $job = new class('madison420ivy', 'job-test', now()->timestamp) extends RefreshProfileJob
        {
            public int $fakeAttempts = 1;

            public array $releasedWith = [];

            public ?RuntimeException $failedWith = null;

            public function attempts()
            {
                return $this->fakeAttempts;
            }

            public function release($delay = 0)
            {
                $this->releasedWith[] = $delay;
            }

            public function fail($e = null)
            {
                $this->failedWith = $e;

                return $this;
            }
        };
        $job->fakeAttempts = $attempt;
        $job->job = new \stdClass();

        config($config + [
            'refresh.retry.max_attempts' => 5,
            'refresh.retry.rate_limit.min_seconds' => 1,
            'refresh.retry.rate_limit.max_seconds' => 3,
            'refresh.retry.transient.base_seconds' => 2,
            'refresh.retry.transient.max_seconds' => 15,
            'refresh.retry.transient.jitter_seconds' => 1,
        ]);

        $this->app->instance(OnlyFansClient::class, new FakeOnlyFansClient([$upstreamResponse]));
        $job->handle($this->app->make(ProfileRefresher::class), new RefreshRetryPolicy());

        return $job;
    }

    public function test_rate_limit_releases_job_with_randomized_delay_and_preserves_data(): void
    {
        $profile = $this->seedProfile();

        $job = $this->runJob(1, new RateLimitedException('HTTP 429 rate limited', null));

        $this->assertCount(1, $job->releasedWith);
        $this->assertGreaterThanOrEqual(1, $job->releasedWith[0]);
        $this->assertLessThanOrEqual(3, $job->releasedWith[0]);
        $this->assertNull($job->failedWith);
        $this->assertSame(120000, $profile->fresh()->likes);
        $this->assertSame('rate_limited', $profile->fresh()->last_attempt_status);
    }

    public function test_transient_failure_releases_with_exponential_backoff(): void
    {
        $profile = $this->seedProfile();

        $job = $this->runJob(2, new TransientUpstreamException('HTTP 500 empty body', 500));

        $this->assertCount(1, $job->releasedWith);
        $this->assertGreaterThanOrEqual(4, $job->releasedWith[0]);
        $this->assertLessThanOrEqual(5, $job->releasedWith[0]);
        $this->assertSame(120000, $profile->fresh()->likes);
        $this->assertSame(10, $profile->fresh()->revision);
    }

    public function test_permanent_failure_does_not_retry_and_schedules_next_refresh(): void
    {
        $profile = $this->seedProfile();

        $job = $this->runJob(1, new InvalidProfileResponseException('Missing likes field'));

        $this->assertSame([], $job->releasedWith);
        $this->assertNotNull($job->failedWith);
        $fresh = $profile->fresh();
        $this->assertSame(120000, $fresh->likes);
        $this->assertSame(10, $fresh->revision);
        $this->assertSame('invalid_response', $fresh->last_attempt_status);
        $this->assertTrue($fresh->next_refresh_at->greaterThan(now()->addHours(23)), '120k likes should schedule next refresh in 24h after terminal failure.');
    }

    public function test_retries_stop_at_max_attempts(): void
    {
        $profile = $this->seedProfile();

        $job = $this->runJob(5, new RateLimitedException('HTTP 429 rate limited', null));

        $this->assertSame([], $job->releasedWith);
        $this->assertNotNull($job->failedWith);
        $fresh = $profile->fresh();
        $this->assertSame(120000, $fresh->likes);
        $this->assertSame('rate_limited', $fresh->last_attempt_status);
        $this->assertTrue($fresh->next_refresh_at->greaterThan(now()->addHours(23)));
    }
}

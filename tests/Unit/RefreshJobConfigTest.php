<?php

namespace Tests\Unit;

use App\Jobs\RefreshProfileJob;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Tests\TestCase;

class RefreshJobConfigTest extends TestCase
{
    public function test_timeout_and_retry_invariants_are_aligned(): void
    {
        $job = new RefreshProfileJob('madison420ivy');
        $middleware = $job->middleware()[0];

        $this->assertInstanceOf(WithoutOverlapping::class, $middleware);
        $this->assertSame(5, $job->tries());
        $this->assertSame(25, $job->timeout);

        $workerTimeout = (int) config('horizon.defaults.supervisor-1.timeout');
        $retryAfter = (int) config('queue.connections.redis.retry_after');

        $this->assertGreaterThan($job->timeout, $workerTimeout, 'Horizon worker timeout must exceed job timeout.');
        $this->assertGreaterThan($workerTimeout, $retryAfter, 'Redis retry_after must exceed worker timeout to prevent duplicate delivery.');
        $this->assertGreaterThan($job->timeout, $middleware->expiresAfter, 'WithoutOverlapping lock must outlive the longest job attempt.');
        $this->assertLessThan($retryAfter, $middleware->expiresAfter, 'Stale overlap lock should expire before Redis redelivers after a crash.');
        $this->assertTrue($job->failOnTimeout);
    }
}

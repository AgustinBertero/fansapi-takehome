<?php

namespace Tests\Unit;

use App\Services\OnlyFans\RefreshRetryPolicy;
use Tests\TestCase;

class RefreshRetryPolicyTest extends TestCase
{
    public function test_rate_limit_without_retry_after_uses_randomized_delay_between_bounds(): void
    {
        config([
            'refresh.retry.rate_limit.min_seconds' => 1,
            'refresh.retry.rate_limit.max_seconds' => 3,
        ]);

        $delays = [];
        for ($i = 0; $i < 25; $i++) {
            $delay = (new RefreshRetryPolicy())->delayFor('rate_limited', 1, null);
            $this->assertGreaterThanOrEqual(1, $delay);
            $this->assertLessThanOrEqual(3, $delay);
            $delays[] = $delay;
        }

        $this->assertGreaterThan(1, count(array_unique($delays)), 'Delay should be randomized, not fixed.');
    }

    public function test_retry_after_header_is_honoured_and_capped(): void
    {
        config([
            'refresh.retry.rate_limit.min_seconds' => 1,
            'refresh.retry.rate_limit.max_seconds' => 3,
            'refresh.retry.rate_limit.retry_after_cap_seconds' => 300,
        ]);

        $policy = new RefreshRetryPolicy();
        $this->assertSame(12, $policy->delayFor('rate_limited', 1, 12));
        $this->assertSame(300, $policy->delayFor('rate_limited', 1, 99999));
    }

    public function test_transient_failures_use_bounded_exponential_backoff_with_jitter(): void
    {
        config([
            'refresh.retry.transient.base_seconds' => 2,
            'refresh.retry.transient.max_seconds' => 10,
            'refresh.retry.transient.jitter_seconds' => 1,
        ]);

        $policy = new RefreshRetryPolicy();

        $first = $policy->delayFor('transient_failure', 1);
        $second = $policy->delayFor('transient_failure', 2);
        $tenth = $policy->delayFor('transient_failure', 10);

        $this->assertGreaterThanOrEqual(2, $first);
        $this->assertLessThanOrEqual(3, $first);
        $this->assertGreaterThanOrEqual(4, $second);
        $this->assertLessThanOrEqual(5, $second);
        $this->assertGreaterThanOrEqual(10, $tenth);
        $this->assertLessThanOrEqual(11, $tenth);
    }
}

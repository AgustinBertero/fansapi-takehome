<?php

namespace App\Services\OnlyFans;

class RefreshRetryPolicy
{
    /**
     * Randomized delay for rate limits (no Retry-After) and exponential backoff with jitter for
     * transient failures. Retry-After is honoured when present, capped to avoid unbounded delays.
     */
    public function delayFor(string $outcome, int $attempt, ?int $retryAfter = null): int
    {
        if ($outcome === 'rate_limited') {
            $min = max(1, (int) config('refresh.retry.rate_limit.min_seconds', 1));
            $max = max($min, (int) config('refresh.retry.rate_limit.max_seconds', 3));

            if ($retryAfter !== null && $retryAfter > 0) {
                $cap = max($min, (int) config('refresh.retry.rate_limit.retry_after_cap_seconds', 300));

                return max($min, min($retryAfter, $cap));
            }

            return random_int($min, $max);
        }

        $base = max(1, (int) config('refresh.retry.transient.base_seconds', 2));
        $max = max($base, (int) config('refresh.retry.transient.max_seconds', 15));
        $jitter = max(0, (int) config('refresh.retry.transient.jitter_seconds', 1));

        $exponential = min($max, $base * (2 ** max(0, $attempt - 1)));

        return $exponential + ($jitter > 0 ? random_int(0, $jitter) : 0);
    }
}

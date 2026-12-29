<?php

namespace App\Services\OnlyFans;

use App\Exceptions\Upstream\InvalidProfileResponseException;
use App\Exceptions\Upstream\PermanentUpstreamException;
use App\Exceptions\Upstream\RateLimitedException;
use App\Exceptions\Upstream\TransientUpstreamException;
use Illuminate\Support\Facades\Cache;

/**
 * Deterministic local upstream simulator backed by fixtures.
 *
 * It lets tests/workloads exercise legacy vs nested formats, 429 bursts without Retry-After,
 * and 500 empty-body failures without calling onlyfans.com.
 */
class SimulatedOnlyFansClient implements OnlyFansClient
{
    public function fetch(string $username): array
    {
        $profiles = config('services.onlyfans.simulator.profiles', []);
        $settings = $profiles[$username] ?? null;

        if (! is_array($settings)) {
            throw new PermanentUpstreamException("Unknown simulated profile {$username}", 404);
        }

        $calls = $this->incrementCalls($username);
        $rateLimitFirst = (int) ($settings['rate_limit_first'] ?? 0);

        if ($calls <= $rateLimitFirst) {
            // Mirrors the upstream incident: HTTP 429 without Retry-After.
            throw new RateLimitedException('Simulated upstream rate limit (HTTP 429, no Retry-After)', null);
        }

        $transientFirst = (int) ($settings['transient_failures_first'] ?? 0);
        if ($calls > $rateLimitFirst && $calls <= $rateLimitFirst + $transientFirst) {
            throw new TransientUpstreamException('Simulated upstream server error (HTTP 500, empty body)', 500);
        }

        $successIndex = max(0, $calls - $rateLimitFirst - $transientFirst - 1);
        $revision = (int) $settings['base_revision'] + ($successIndex * (int) ($settings['revision_increment'] ?? 1));
        $likes = (int) $settings['base_likes'] + ($successIndex * (int) ($settings['likes_increment'] ?? 0));

        $fixturePath = config('services.onlyfans.simulator.fixtures_path').'/'.$settings['fixture'];
        $raw = is_file($fixturePath) ? json_decode((string) file_get_contents($fixturePath), true) : null;
        if (! is_array($raw)) {
            throw new InvalidProfileResponseException('Simulator fixture is missing or invalid JSON');
        }

        $raw['username'] = $username;
        $raw['revision'] = $revision;

        if (($settings['format'] ?? 'nested') === 'nested') {
            unset($raw['likes']);
            $raw['profile'] = ['likes' => $likes];
        } else {
            $raw['likes'] = $likes;
        }

        return $raw;
    }

    public function resetState(): void
    {
        foreach (array_keys(config('services.onlyfans.simulator.profiles', [])) as $username) {
            Cache::forget($this->callsKey($username));
        }
    }

    private function incrementCalls(string $username): int
    {
        $key = $this->callsKey($username);
        Cache::add($key, 0, now()->addHour());

        return (int) Cache::increment($key);
    }

    private function callsKey(string $username): string
    {
        return "onlyfans:simulator:calls:{$username}";
    }
}

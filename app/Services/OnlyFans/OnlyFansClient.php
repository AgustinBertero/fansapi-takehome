<?php

namespace App\Services\OnlyFans;

interface OnlyFansClient
{
    /**
     * Fetch the full profile payload for a username.
     *
     * Implementations map HTTP failures to the typed exceptions in App\Exceptions\Upstream.
     *
     * @return array<string, mixed>
     *
     * @throws \App\Exceptions\Upstream\RateLimitedException
     * @throws \App\Exceptions\Upstream\TransientUpstreamException
     * @throws \App\Exceptions\Upstream\PermanentUpstreamException
     * @throws \App\Exceptions\Upstream\InvalidProfileResponseException
     */
    public function fetch(string $username): array;
}

<?php

namespace App\Services\OnlyFans;

use App\Exceptions\Upstream\InvalidProfileResponseException;
use App\Exceptions\Upstream\PermanentUpstreamException;
use App\Exceptions\Upstream\RateLimitedException;
use App\Exceptions\Upstream\TransientUpstreamException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class HttpOnlyFansClient implements OnlyFansClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeout = 10,
        private readonly int $connectTimeout = 5,
        private readonly string $userAgent = 'FansAPI-Test/1.0',
    ) {}

    public function fetch(string $username): array
    {
        $url = rtrim($this->baseUrl, '/').'/'.rawurlencode($username);

        try {
            $response = Http::acceptJson()
                ->timeout($this->timeout)
                ->connectTimeout($this->connectTimeout)
                ->withHeaders(['User-Agent' => $this->userAgent])
                ->get($url);
        } catch (ConnectionException) {
            throw new TransientUpstreamException('Upstream request failed or timed out');
        }

        $status = $response->status();

        if ($status === 429) {
            $retryAfter = $response->header('Retry-After');
            $retryAfterSeconds = is_string($retryAfter) && ctype_digit(trim($retryAfter))
                ? (int) trim($retryAfter)
                : null;

            throw new RateLimitedException('Upstream rate limit reached (HTTP 429)', $retryAfterSeconds);
        }

        if ($status >= 500) {
            throw new TransientUpstreamException("Upstream server error (HTTP {$status})", $status);
        }

        if ($status >= 400) {
            throw new PermanentUpstreamException("Upstream rejected the request (HTTP {$status})", $status);
        }

        if ($status !== 200) {
            throw new TransientUpstreamException("Unexpected upstream status (HTTP {$status})", $status);
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new InvalidProfileResponseException('Upstream response was empty or not valid JSON');
        }

        return $payload;
    }
}

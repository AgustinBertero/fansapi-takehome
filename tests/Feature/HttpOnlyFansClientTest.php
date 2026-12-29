<?php

namespace Tests\Feature;

use App\Exceptions\Upstream\InvalidProfileResponseException;
use App\Exceptions\Upstream\PermanentUpstreamException;
use App\Exceptions\Upstream\RateLimitedException;
use App\Exceptions\Upstream\TransientUpstreamException;
use App\Services\OnlyFans\HttpOnlyFansClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HttpOnlyFansClientTest extends TestCase
{
    private function client(): HttpOnlyFansClient
    {
        return new HttpOnlyFansClient('https://onlyfans.test', 5, 2, 'FansAPI-Test/1.0');
    }

    public function test_maps_429_without_retry_after_to_rate_limited(): void
    {
        Http::fake(['*' => Http::response('', 429)]);
        $this->expectException(RateLimitedException::class);

        try {
            $this->client()->fetch('madison420ivy');
        } catch (RateLimitedException $e) {
            $this->assertNull($e->retryAfter);
            throw $e;
        }
    }

    public function test_maps_500_empty_body_to_transient_failure(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $this->expectException(TransientUpstreamException::class);
        $this->client()->fetch('madison420ivy');
    }

    public function test_maps_404_to_permanent_failure(): void
    {
        Http::fake(['*' => Http::response('', 404)]);
        $this->expectException(PermanentUpstreamException::class);
        $this->client()->fetch('madison420ivy');
    }

    public function test_maps_invalid_json_200_to_invalid_response(): void
    {
        Http::fake(['*' => Http::response('not json', 200)]);
        $this->expectException(InvalidProfileResponseException::class);
        $this->client()->fetch('madison420ivy');
    }

    public function test_valid_200_returns_decoded_payload(): void
    {
        Http::fake(['*' => Http::response(['username' => 'madison420ivy', 'profile' => ['likes' => 121000], 'revision' => 11], 200)]);

        $payload = $this->client()->fetch('madison420ivy');

        $this->assertSame(121000, $payload['profile']['likes']);
        $this->assertSame(11, $payload['revision']);
    }
}

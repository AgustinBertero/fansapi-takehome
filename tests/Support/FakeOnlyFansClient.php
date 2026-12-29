<?php

namespace Tests\Support;

use App\Services\OnlyFans\OnlyFansClient;
use Throwable;

class FakeOnlyFansClient implements OnlyFansClient
{
    public array $calls = [];

    /** @param array<int, array<string, mixed>|Throwable> $responses */
    public function __construct(private array $responses) {}

    public function fetch(string $username): array
    {
        $this->calls[] = $username;
        $index = count($this->calls) - 1;
        $response = $this->responses[min($index, count($this->responses) - 1)];

        if ($response instanceof Throwable) {
            throw $response;
        }

        return $response;
    }
}

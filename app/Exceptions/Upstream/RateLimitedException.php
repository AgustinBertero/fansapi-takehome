<?php

namespace App\Exceptions\Upstream;

use RuntimeException;

class RateLimitedException extends RuntimeException
{
    public ?int $httpStatus = 429;

    public function __construct(
        string $message = 'Upstream rate limit reached (HTTP 429)',
        public ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }
}

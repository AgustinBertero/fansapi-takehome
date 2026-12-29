<?php

namespace App\Exceptions\Upstream;

use RuntimeException;

class TransientUpstreamException extends RuntimeException
{
    public function __construct(
        string $message = 'Temporary upstream error',
        public ?int $httpStatus = null,
    ) {
        parent::__construct($message);
    }
}

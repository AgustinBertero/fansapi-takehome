<?php

namespace App\Exceptions\Upstream;

use RuntimeException;

class PermanentUpstreamException extends RuntimeException
{
    public function __construct(
        string $message = 'Upstream rejected the request',
        public ?int $httpStatus = null,
    ) {
        parent::__construct($message);
    }
}

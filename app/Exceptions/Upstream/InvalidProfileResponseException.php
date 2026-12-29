<?php

namespace App\Exceptions\Upstream;

use RuntimeException;

class InvalidProfileResponseException extends RuntimeException
{
    public ?int $httpStatus = null;

    public function __construct(string $message = 'Invalid profile response payload')
    {
        parent::__construct($message);
    }
}

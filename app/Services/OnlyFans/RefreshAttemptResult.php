<?php

namespace App\Services\OnlyFans;

final readonly class RefreshAttemptResult
{
    public function __construct(
        public string $outcome,
        public bool $accepted = false,
        public bool $retryable = false,
        public ?int $retryAfter = null,
        public ?int $httpStatus = null,
        public ?string $error = null,
        public ?int $incomingRevision = null,
        public ?int $incomingLikes = null,
    ) {}

    public static function success(int $revision, int $likes, ?int $httpStatus = 200): self
    {
        return new self(
            outcome: 'success',
            accepted: true,
            retryable: false,
            httpStatus: $httpStatus,
            incomingRevision: $revision,
            incomingLikes: $likes,
        );
    }

    public static function ignored(string $outcome, int $revision, int $likes, ?int $httpStatus = 200): self
    {
        return new self(
            outcome: $outcome, // stale | duplicate
            accepted: false,
            retryable: false,
            httpStatus: $httpStatus,
            incomingRevision: $revision,
            incomingLikes: $likes,
        );
    }

    public static function failure(
        string $outcome,
        bool $retryable,
        ?int $retryAfter = null,
        ?int $httpStatus = null,
        ?string $error = null,
    ): self {
        return new self(
            outcome: $outcome, // rate_limited | transient_failure | permanent_failure | invalid_response
            accepted: false,
            retryable: $retryable,
            retryAfter: $retryAfter,
            httpStatus: $httpStatus,
            error: $error,
        );
    }

    public function isSuccessful(): bool
    {
        return $this->outcome === 'success';
    }

    public function isIgnored(): bool
    {
        return in_array($this->outcome, ['stale', 'duplicate'], true);
    }

    public function isPermanentFailure(): bool
    {
        return ! $this->retryable && ! $this->isSuccessful() && ! $this->isIgnored();
    }
}

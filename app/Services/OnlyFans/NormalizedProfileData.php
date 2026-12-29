<?php

namespace App\Services\OnlyFans;

final readonly class NormalizedProfileData
{
    public function __construct(
        public string $username,
        public ?int $upstreamId,
        public ?string $name,
        public ?string $displayName,
        public ?string $avatarUrl,
        public ?string $about,
        public int $likes,
        public int $revision,
        public ?array $profile,
        public array $payload,
    ) {}
}

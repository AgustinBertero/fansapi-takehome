<?php

namespace App\Services\OnlyFans;

use App\Exceptions\Upstream\InvalidProfileResponseException;

class ProfileResponseNormalizer
{
    /**
     * Accept both upstream response shapes:
     *  - legacy:  {"likes": 120000, "revision": 10, ...}
     *  - changed: {"profile": {"likes": 121000}, "revision": 11, ...}
     *
     * Missing likes is invalid. Explicit integer 0 is valid. Negative, non-integer or
     * non-numeric likes values are rejected before any stored profile data is touched.
     */
    public function normalize(string $username, array $payload): NormalizedProfileData
    {
        $revision = $payload['revision'] ?? null;
        if (! is_int($revision) || $revision < 0) {
            throw new InvalidProfileResponseException('Invalid or missing revision');
        }

        $profile = null;
        if (array_key_exists('profile', $payload)) {
            if (! is_array($payload['profile'])) {
                throw new InvalidProfileResponseException('Malformed profile object');
            }
            $profile = $payload['profile'];
        }

        if ($profile !== null && array_key_exists('likes', $profile)) {
            $likes = $profile['likes'];
        } elseif (array_key_exists('likes', $payload)) {
            $likes = $payload['likes'];
        } else {
            throw new InvalidProfileResponseException('Missing likes field');
        }

        if (! is_int($likes) || $likes < 0) {
            throw new InvalidProfileResponseException('Invalid likes value');
        }

        $stringOrNull = function (array $source, string $key): ?string {
            $value = $source[$key] ?? null;

            return is_string($value) && $value !== '' ? $value : null;
        };

        return new NormalizedProfileData(
            username: $username,
            upstreamId: is_int($payload['id'] ?? null) ? $payload['id'] : null,
            name: $stringOrNull($payload, 'name'),
            displayName: $stringOrNull($payload, 'displayName') ?? $stringOrNull($payload, 'display_name'),
            avatarUrl: $stringOrNull($payload, 'avatar') ?? $stringOrNull($payload, 'avatarUrl'),
            about: $stringOrNull($payload, 'about'),
            likes: $likes,
            revision: $revision,
            profile: $profile,
            payload: $payload,
        );
    }
}

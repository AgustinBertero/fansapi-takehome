<?php

return [
    // Refresh cadence: profiles with likes strictly greater than the threshold refresh every 24h; everyone else every 72h.
    'cadence' => [
        'high_likes_threshold' => 100000,
        'high_likes_hours' => 24,
        'default_hours' => 72,
    ],

    'retry' => [
        'max_attempts' => (int) env('REFRESH_MAX_ATTEMPTS', 5),

        'rate_limit' => [
            'min_seconds' => (int) env('REFRESH_RATE_LIMIT_MIN_SECONDS', 1),
            'max_seconds' => (int) env('REFRESH_RATE_LIMIT_MAX_SECONDS', 3),
            'retry_after_cap_seconds' => (int) env('REFRESH_RETRY_AFTER_CAP_SECONDS', 300),
        ],

        'transient' => [
            'base_seconds' => (int) env('REFRESH_TRANSIENT_BASE_SECONDS', 2),
            'max_seconds' => (int) env('REFRESH_TRANSIENT_MAX_SECONDS', 15),
            'jitter_seconds' => (int) env('REFRESH_TRANSIENT_JITTER_SECONDS', 1),
        ],
    ],

    'job' => [
        'timeout_seconds' => (int) env('REFRESH_JOB_TIMEOUT', 25),
        'overlap_expires_seconds' => (int) env('REFRESH_OVERLAP_EXPIRES', 60),
        'overlap_release_seconds' => (int) env('REFRESH_OVERLAP_RELEASE', 5),
        'unique_for_seconds' => (int) env('REFRESH_UNIQUE_FOR', 3600),
    ],
];

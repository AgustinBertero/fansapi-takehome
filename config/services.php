<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'onlyfans' => [
        // 'http' calls ONLYFANS_BASE_URL; 'simulator' replays local fixtures for tests/workloads.
        'driver' => env('ONLYFANS_DRIVER', 'simulator'),
        'base_url' => env('ONLYFANS_BASE_URL', 'https://onlyfans.com'),
        'timeout' => (int) env('ONLYFANS_TIMEOUT', 10),
        'connect_timeout' => (int) env('ONLYFANS_CONNECT_TIMEOUT', 5),
        'user_agent' => env('ONLYFANS_USER_AGENT', 'FansAPI-Test/1.0'),

        'simulator' => [
            'fixtures_path' => base_path('fixtures/upstream'),
            'profiles' => [
                'madison420ivy' => [
                    'fixture' => 'madison420ivy.json',
                    'format' => 'nested',
                    'base_likes' => 121000,
                    'base_revision' => 11,
                    'likes_increment' => 1000,
                    'revision_increment' => 1,
                    'rate_limit_first' => (int) env('ONLYFANS_SIM_RATE_LIMIT_FIRST', 3),
                    'transient_failures_first' => (int) env('ONLYFANS_SIM_TRANSIENT_FIRST', 0),
                ],
                'luna_art' => [
                    'fixture' => 'luna_art.json',
                    'format' => 'nested',
                    'base_likes' => 50500,
                    'base_revision' => 21,
                    'likes_increment' => 100,
                    'revision_increment' => 1,
                    'rate_limit_first' => 0,
                    'transient_failures_first' => 0,
                ],
            ],
        ],
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];

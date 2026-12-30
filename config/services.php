<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'enterprise_integration' => [
        'enabled' => (bool) env('INTEGRATION_ENABLED', false),
        'dotnet_base_url' => rtrim((string) env('INTEGRATION_DOTNET_BASE_URL', ''), '/'),
        'service_token' => (string) env('INTEGRATION_SERVICE_TOKEN', ''),
        'hmac_secret' => (string) env('INTEGRATION_HMAC_SECRET', ''),
        'max_clock_skew_seconds' => (int) env('INTEGRATION_MAX_CLOCK_SKEW_SECONDS', 300),
        'timeout_seconds' => (int) env('INTEGRATION_TIMEOUT_SECONDS', 5),
        'max_retries' => (int) env('INTEGRATION_MAX_RETRIES', 5),
    ],

    'db_watch' => [
        'token' => (string) env('DB_WATCH_TOKEN', ''),
        'allowed_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('DB_WATCH_ALLOWED_IPS', ''))
        ))),
    ],

];

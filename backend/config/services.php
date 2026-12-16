<?php

return [
    'stripe' => [
        'mode' => env('TRAZACOST_STRIPE_MODE', 'disabled'),
        'key' => env('TRAZACOST_STRIPE_KEY'),
        'webhook_secret' => env('TRAZACOST_STRIPE_WEBHOOK_SECRET'),
        'return_url' => env('TRAZACOST_STRIPE_RETURN_URL', env('APP_URL')),
        'automatic_tax' => env('TRAZACOST_STRIPE_AUTOMATIC_TAX', false),
    ],
    'github_repositories' => [
        'id' => env('TRAZACOST_GITHUB_CLIENT_ID'),
        'secret' => env('TRAZACOST_GITHUB_CLIENT_SECRET'),
        'callback' => env('TRAZACOST_GITHUB_CALLBACK', rtrim((string) env('APP_URL'), '/').'/api/github/callback'),
    ],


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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];

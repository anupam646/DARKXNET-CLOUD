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

    'darkxnet' => [
        'razorpay' => [
            'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        ],
        'pnlcs_webhook_secret' => env('PNLCS_WEBHOOK_SECRET'),
        'providers' => [
            'pnlcs' => [
                'enabled' => filter_var(env('PNLCS_ENABLED', false), FILTER_VALIDATE_BOOL),
                'url' => env('PNLCS_API_URL'),
                'identifier' => env('PNLCS_API_IDENTIFIER'),
                'secret' => env('PNLCS_API_SECRET'),
            ],
            'coolify' => [
                'enabled' => filter_var(env('COOLIFY_ENABLED', false), FILTER_VALIDATE_BOOL),
                'url' => env('COOLIFY_API_URL'),
                'token' => env('COOLIFY_API_TOKEN'),
            ],
            'pelican' => [
                'enabled' => filter_var(env('PELICAN_ENABLED', false), FILTER_VALIDATE_BOOL),
                'url' => env('PELICAN_API_URL'),
                'application_key' => env('PELICAN_APPLICATION_KEY'),
            ],
        ],
    ],

];

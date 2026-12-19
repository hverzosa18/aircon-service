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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'payments' => [
        'driver' => env('PAYMENTS_DRIVER', 'fake'), // fake (local testing) or paymongo
        'paymongo_secret_key' => env('PAYMONGO_SECRET_KEY'),
        'paymongo_webhook_secret' => env('PAYMONGO_WEBHOOK_SECRET'),
        'paymongo_methods' => explode(',', env('PAYMONGO_METHODS', 'gcash,paymaya,card')),
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'), // log or semaphore
        'semaphore_key' => env('SEMAPHORE_API_KEY'),
        'sender_name' => env('SMS_SENDER_NAME'),
    ],

];

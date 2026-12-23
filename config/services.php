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
    
    'sportmonks' => [
    'token' => env('SPORTMONKS_TOKEN'),
    'base_url' => env('SPORTMONKS_BASE_URL'),
    ],
    
    'twilio' => [
    'sid'   => env('TWILIO_SID'),
    'token' => env('TWILIO_AUTH_TOKEN'),
    'verify_service_sid' => env('TWILIO_VERIFY_SERVICE_SID'),

    ],
    
    'stripe' => [
        'publishable_key' => env('STRIPE_PUBLISHABLE'),
        'secret_key' => env('STRIPE_SECRET'),
        'phone' => env('TWILIO_PHONE_NUMBER'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'connect_webhook_secret' => env('connect_webhook_secret'),
        'currency' => env('STRIPE_CURRENCY', 'usd'),
        'tokens_per_usd' => (int) env('TOKENS_PER_USD', 10),
        'country' => env('STRIPE_COUNTRY', 'US'),
        'api_version' => env('STRIPE_API_VERSION', '2026-06-24.dahlia'),
        'return_url' => env('STRIPE_RETURN_URL', env('APP_URL')),
        'refresh_url' => env('STRIPE_REFRESH_URL', env('APP_URL')),
        
    ],
    
    'us_lottery' => [
    'api_key' => env('US_LOTTERY_API_KEY'),
    'base_url' => 'https://uslotteryapi.com/api/v1',
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];

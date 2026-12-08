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

    /*
    |--------------------------------------------------------------------------
    | Binance Pay (Crypto Gateway & Settlement Bridge)
    |--------------------------------------------------------------------------
    */
    'binance' => [
        'api_key'    => env('BINANCE_PAY_API_KEY'),
        'secret_key' => env('BINANCE_PAY_SECRET_KEY'),
        'merchant_id'=> env('BINANCE_PAY_MERCHANT_ID'),
        'base_url'   => env('BINANCE_PAY_BASE_URL', 'https://bapi.binance.com'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Meta Pixel (Facebook / Instagram Ads Telemetry)
    |--------------------------------------------------------------------------
    */
    'meta' => [
        'pixel_id' => env('META_PIXEL_ID', '1125103290243049'),
    ],

];

<?php

return [

    /*
    |--------------------------------------------------------------------------
    | BizBot API URL
    |--------------------------------------------------------------------------
    | The base URL of the BizBot API.
    */
    'api_url' => env('BIZBOT_API_URL', 'https://api.bizbot.one'),

    /*
    |--------------------------------------------------------------------------
    | BizBot API Key
    |--------------------------------------------------------------------------
    | Your BizBot API key. Set this in your .env file.
    | BIZBOT_API_KEY=your_api_key_here
    */
    'api_key' => env('BIZBOT_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | BizBot Channel GUID
    |--------------------------------------------------------------------------
    | Your BizBot WhatsApp channel GUID. Set this in your .env file.
    | BIZBOT_CHANNEL_GUID=your_channel_guid_here
    */
    'channel_guid' => env('BIZBOT_CHANNEL_GUID'),

    /*
    |--------------------------------------------------------------------------
    | SMS Configuration
    |--------------------------------------------------------------------------
    | SMS provider settings. Supported: "bulksmsbd", "greenweb"
    */
    'sms' => [
        'provider' => env('BIZBOT_SMS_PROVIDER', 'bulksmsbd'),
        'api_key' => env('BIZBOT_SMS_API_KEY'),
        'sender_id' => env('BIZBOT_SMS_SENDER_ID'), // Required for BulkSMSBD
        'timeout' => env('BIZBOT_SMS_TIMEOUT'), // Optional: overrides global timeout
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Timeout
    |--------------------------------------------------------------------------
    | Timeout in seconds for API requests.
    */
    'timeout' => env('BIZBOT_TIMEOUT', 15),

];

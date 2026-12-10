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

    // Layanan WhatsApp internal (whatsapp-service/). Kontrak: project_doc/domains/12-whatsapp-service/backend.md.
    // Timeout (detik) bukan env, nilai keputusan D-198: kirim = SEND_TIMEOUT service (20 dtk) + 5 dtk margin.
    'whatsapp' => [
        'url' => env('WHATSAPP_SERVICE_URL', 'http://127.0.0.1:3001'),
        'secret' => env('WHATSAPP_SERVICE_SECRET'),
        'connect_timeout' => 2,
        'send_timeout' => 25,
        'status_timeout' => 5,
        // Reset pairing (D-202): logout ke WhatsApp ≤ 3 dtk di service + pindah sesi, melebihi status_timeout.
        'reset_timeout' => 10,
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];

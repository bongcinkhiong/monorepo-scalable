<?php

return [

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

    'auth' => [
        'url' => env('AUTH_SERVICE_URL', 'http://localhost:8001'),
        'urls' => explode(',', env('AUTH_SERVICE_URLS', 'http://localhost:8001,http://localhost:8011')),

    ],

    'puisi' => [
        'url' => env('PUISI_SERVICE_URL', 'http://localhost:8002'),
    ],

    'card' => [
        'url' => env('CARD_SERVICE_URL', 'http://localhost:8003'),
    ],

    'tts' => [
        'url' => env('TTS_SERVICE_URL', 'http://localhost:8003'),
    ],

    'search' => [
        'url' => env('SEARCH_SERVICE_URL', 'http://localhost:8004'),
    ],

    'interaction' => [
        'url' => env('INTERACTION_SERVICE_URL', 'http://localhost:8005'),
    ],

];

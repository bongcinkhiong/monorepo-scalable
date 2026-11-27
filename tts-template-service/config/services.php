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

    'rabbitmq' => [
        'host' => env('RABBITMQ_HOST', '127.0.0.1'),
        'port' => (int) env('RABBITMQ_PORT', 5672),
        'user' => env('RABBITMQ_USER', 'guest'),
        'password' => env('RABBITMQ_PASSWORD', 'guest'),
        'vhost' => env('RABBITMQ_VHOST', '/'),
        'exchange' => env('RABBITMQ_EXCHANGE', 'poem.events'),
        'queue' => env('RABBITMQ_QUEUE', 'tts_poem_queue'),
    ],

    'elevenlabs' => [
        'api_key' => env('ELEVENLABS_API_KEY'),
        'base_url' => env('ELEVENLABS_BASE_URL', 'https://api.elevenlabs.io'),
        'voice_id' => env('ELEVENLABS_VOICE_ID', 'CwhRBWXzGAHq8TQ4Fs17'),
        'model_id' => env('ELEVENLABS_MODEL_ID', 'eleven_v4_turbo'),
        'timeout' => (float) env('ELEVENLABS_TIMEOUT', 3.0),
        'connect_timeout' => (float) env('ELEVENLABS_CONNECT_TIMEOUT', 1.5),
        'cb_failure_threshold' => (int) env('ELEVENLABS_CB_THRESHOLD', 3),
        'cb_cooldown_seconds' => (int) env('ELEVENLABS_CB_COOLDOWN', 30),
    ],

    'tts' => [
        'local_driver' => env('TTS_LOCAL_DRIVER', 'auto'),
        'local_voice' => env('TTS_LOCAL_VOICE', 'id'),
        'upgrade_delay_seconds' => (int) env('TTS_UPGRADE_DELAY_SECONDS', 15),
        'max_upgrade_attempts' => (int) env('TTS_MAX_UPGRADE_ATTEMPTS', 5),
    ],

];

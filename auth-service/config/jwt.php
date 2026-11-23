<?php

return [
    'private_key' => env('JWT_PRIVATE_KEY_PATH', storage_path('jwt/private.pem')),
    'public_key'  => env('JWT_PUBLIC_KEY_PATH', storage_path('jwt/public.pem')),
    'ttl'         => (int) env('JWT_TTL_MINUTES', 60),
    'issuer'      => env('JWT_ISSUER', 'auth-service'),
];

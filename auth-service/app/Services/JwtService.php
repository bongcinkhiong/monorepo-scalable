<?php

namespace App\Services;

use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Str;

class JwtService
{
    public function issue(User $user): string
    {
        $now = time();

        $payload = [
            'iss'   => config('jwt.issuer'),
            'sub'   => (string) $user->id,
            'name'  => $user->name,
            'email' => $user->email,
            'iat'   => $now,
            'exp'   => $now + config('jwt.ttl') * 60,
            'jti'   => (string) Str::uuid(),
        ];

        return JWT::encode($payload, file_get_contents(config('jwt.private_key')), 'RS256');
    }

    public function decode(string $token): object
    {
        return JWT::decode(
            $token,
            new Key(file_get_contents(config('jwt.public_key')), 'RS256')
        );
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

class VerifyTokenViaAuthService
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (!$token) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $key = 'auth:token:' . hash('sha256', $token);

        $user = Cache::remember($key, 120, function () use ($token) {
            try {
                $res = Http::withToken($token)
                    ->acceptJson()
                    ->timeout(3)
                    ->get(config('services.auth.url') . '/api/me');
            } catch (\Throwable $e) {
                return null;
            }

            return $res->successful() ? $res->json() : null;
        });

        if (!$user) {
            Cache::forget($key);
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $u = $user['data'] ?? $user;

        $request->attributes->set('user_id', (int) $u['id']);
        $request->attributes->set('user_name', $u['name'] ?? null);

        return $next($request);
    }
}

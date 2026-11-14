<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class VerifyAuthToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (!$token) {
            return response()->json([
                'message' => 'Unauthenticated.',
            ], 401);
        }

        try {
            $response = Http::acceptJson()
                ->withToken($token)
                ->timeout(5)
                ->get(
                    rtrim(config('services.auth.url'), '/') . '/api/me'
                );
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Authentication service unavailable.',
            ], 503);
        }

        if (!$response->successful()) {
            return response()->json([
                'message' => 'Invalid or expired token.',
            ], 401);
        }

        $user = $response->json('user')
            ?? $response->json('data')
            ?? $response->json();

        if (!is_array($user) || empty($user['id'])) {
            return response()->json([
                'message' => 'Invalid user data from authentication service.',
            ], 401);
        }

        $request->attributes->set('auth_user_id', (int) $user['id']);
        $request->attributes->set(
            'auth_user_name',
            $user['name'] ?? 'User'
        );

        return $next($request);
    }
}

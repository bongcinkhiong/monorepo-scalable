<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\GenericUser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class VerifyTokenViaAuthService
{
    private const FAILURE_THRESHOLD = 3;   // Open setelah 3 gagal berturut-turut
    private const COOLDOWN_SECONDS  = 10;  // Open -> Half-Open setelah 10 detik

    private const KEY_STATE     = 'cb:auth:state';      // closed | open | half_open
    private const KEY_FAILURES  = 'cb:auth:failures';
    private const KEY_OPENED_AT = 'cb:auth:opened_at';
    private const KEY_PROBE     = 'cb:auth:probe';

    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        if (! $token) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        // Circuit Open: tolak langsung tanpa memanggil Auth Service
        if (! $this->allowRequest()) {
            return $this->unavailable();
        }

        try {
            $response = Http::baseUrl(config('services.auth.url', 'http://auth-service:8000'))
                ->withToken($token)
                ->acceptJson()
                ->connectTimeout(1)
                ->timeout(2)
                ->retry(2, 150, fn ($e) => $e instanceof ConnectionException, throw: false)
                ->get('/api/me');
        } catch (\Throwable $e) {
            // gagal koneksi / timeout -> hitung sebagai kegagalan, balas 503 (bukan 401)
            $this->recordFailure();
            return $this->unavailable();
        }

        if ($response->serverError()) {      // Auth hidup tapi error (5xx, termasuk DB Auth mati)
            $this->recordFailure();
            return $this->unavailable();
        }

        // Auth menjawab (200 atau 401): layanan sehat, circuit ditutup
        $this->recordSuccess();

        if (! $response->successful()) {
            return response()->json(['message' => 'Unauthenticated'], 401);
        }

        $json = $response->json();
        $data = $json['user'] ?? $json['data'] ?? $json;

        $request->attributes->set('user_id', (int) $data['id']);
        $request->attributes->set('user_name', $data['name']);
        $request->setUserResolver(fn () => new GenericUser($data));

        return $next($request);
    }

    private function unavailable()
    {
        return response()
            ->json(['message' => 'Layanan autentikasi sedang tidak tersedia. Coba lagi beberapa saat.'], 503)
            ->header('Retry-After', (string) self::COOLDOWN_SECONDS);
    }

    private function allowRequest(): bool
    {
        try {
            $state = Cache::get(self::KEY_STATE, 'closed');
            if ($state === 'closed') {
                return true;
            }
            if ($state === 'open'
                && (time() - (int) Cache::get(self::KEY_OPENED_AT, 0)) < self::COOLDOWN_SECONDS) {
                return false;
            }
            // cooldown habis / half_open: hanya satu request yang boleh jadi percobaan
            if (Cache::add(self::KEY_PROBE, 1, self::COOLDOWN_SECONDS)) {
                $this->setState('half_open');
                return true;
            }
            return false;
        } catch (\Throwable $e) {
            return true; // cache bermasalah: jangan blokir semua request
        }
    }

    private function recordFailure(): void
    {
        try {
            $state = Cache::get(self::KEY_STATE, 'closed');
            $failures = (int) Cache::get(self::KEY_FAILURES, 0) + 1;
            Cache::put(self::KEY_FAILURES, $failures, 60);

            if ($state === 'half_open' || $failures >= self::FAILURE_THRESHOLD) {
                Cache::put(self::KEY_OPENED_AT, time(), 3600);
                Cache::forget(self::KEY_PROBE);
                $this->setState('open');
            }
        } catch (\Throwable $e) {
            // abaikan
        }
    }

    private function recordSuccess(): void
    {
        try {
            Cache::forget(self::KEY_FAILURES);
            Cache::forget(self::KEY_PROBE);
            if (Cache::get(self::KEY_STATE, 'closed') !== 'closed') {
                $this->setState('closed');
            }
        } catch (\Throwable $e) {
            // abaikan
        }
    }

    private function setState(string $state): void
    {
        $old = Cache::get(self::KEY_STATE, 'closed');
        Cache::put(self::KEY_STATE, $state, 3600);
        if ($old !== $state) {
            Log::warning("[CircuitBreaker] auth -> {$state}");
        }
    }
}

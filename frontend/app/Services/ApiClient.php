<?php

namespace App\Services;

use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ApiClient
{
    private const FAILURE_THRESHOLD = 3;
    private const COOLDOWN_SECONDS  = 10;

    public function call(string $service, string $method, string $path, array $data = [], bool $withToken = true): Response
    {
        if (! $this->allowRequest($service)) {
            return $this->fallback($service);
        }

        $timeout = $service === 'tts' ? 8 : 3;

        $http = Http::acceptJson()
            ->connectTimeout(2)
            ->timeout($timeout)
            ->retry($service === 'tts' ? 0 : 2, 200, fn ($e) => $e instanceof ConnectionException, throw: false);

        if ($withToken && session('auth_token')) {
            $http = $http->withToken(session('auth_token'));
        }

        try {
            $res = $http->{$method}(config("services.{$service}.url") . '/api' . $path, $data);
        } catch (ConnectionException $e) {
            $this->recordFailure($service);
            return $this->fallback($service);
        }

        $res->serverError() ? $this->recordFailure($service) : $this->recordSuccess($service);

        return $res;
    }

    private function allowRequest(string $service): bool
    {
        if (Cache::get("cb:$service:state", 'closed') === 'open') {
            if (time() - Cache::get("cb:$service:opened_at", 0) >= self::COOLDOWN_SECONDS) {
                $this->setState($service, 'half_open');
                return true;
            }
            return false;
        }
        return true;
    }

    private function recordFailure(string $service): void
    {
        $state = Cache::get("cb:$service:state", 'closed');
        Cache::add("cb:$service:failures", 0);
        $failures = Cache::increment("cb:$service:failures");

        if ($state === 'half_open' || $failures >= self::FAILURE_THRESHOLD) {
            Cache::put("cb:$service:opened_at", time());
            $this->setState($service, 'open');
        }
    }

    private function recordSuccess(string $service): void
    {
        Cache::put("cb:$service:failures", 0);
        if (Cache::get("cb:$service:state", 'closed') !== 'closed') {
            $this->setState($service, 'closed');
        }
    }

    private function setState(string $service, string $state): void
    {
        Cache::put("cb:$service:state", $state);
        Log::warning("[CircuitBreaker] $service -> $state");
    }

    private function fallback(string $service): Response
    {
        return new Response(new PsrResponse(
            503,
            ['Content-Type' => 'application/json'],
            json_encode(['message' => "Layanan $service sedang tidak tersedia."])
        ));
    }

    public function fail(Response $res)
    {
        if ($res->status() === 503) {
            return back()->withErrors(['api' => 'Layanan sedang tidak tersedia. Coba lagi beberapa saat.'])->withInput();
        }
        if ($res->status() === 401) {
            $wasLoggedIn = session()->has('auth_token');
            session()->forget(['auth_token', 'auth_user']);

            return $wasLoggedIn
                ? redirect()->route('login')->withErrors(['email' => 'Sesi habis, silakan login lagi.'])
                : back()->withErrors(['email' => 'Email atau password salah.'])->withInput();
        }
        if ($res->status() === 422) {
            return back()->withErrors($res->json('errors') ?? [])->withInput();
        }
        if ($res->status() === 403) {
            return back()->withErrors(['api' => 'Kamu bukan pemilik puisi ini.']);
        }
        return back()->withErrors(['api' => 'Terjadi error dari server (kode ' . $res->status() . ').']);
    }
}

<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class ApiClient
{
    public function call(string $service, string $method, string $path, array $data = [], bool $withToken = true): Response
    {
        $http = Http::acceptJson()->timeout(8);

        if ($withToken && session('auth_token')) {
            $http = $http->withToken(session('auth_token'));
        }

        return $http->{$method}(config("services.{$service}.url") . '/api' . $path, $data);
    }

    public function fail(Response $res)
    {
        if ($res->status() === 401) {
            session()->forget(['auth_token', 'auth_user']);
            return redirect()->route('login')->withErrors(['email' => 'Sesi habis, silakan login lagi.']);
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

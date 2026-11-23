<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class AuthClient
{
    public function request(string $method, string $path, array $data = [], ?string $token = null)
    {
        foreach (config('services.auth.urls') as $base) {
            try {
                $req = Http::acceptJson()->timeout(3);
                if ($token) {
                    $req = $req->withToken($token);
                }

                $res = $req->$method(rtrim(trim($base), '/') . $path, $data);

                // 5xx = instance bermasalah, coba instance berikutnya
                if ($res->serverError()) {
                    continue;
                }

                return $res; // 2xx/4xx (termasuk password salah) dikembalikan apa adanya
            } catch (ConnectionException $e) {
                // instance mati, coba berikutnya
            }
        }

        throw new \RuntimeException('Semua instance auth-service tidak tersedia');
    }
}

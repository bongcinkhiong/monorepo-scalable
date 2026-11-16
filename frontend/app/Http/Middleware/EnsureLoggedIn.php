<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLoggedIn
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!session('auth_token')) {
            return redirect()->route('login')->withErrors(['email' => 'Login dulu ya.']);
        }
        return $next($request);
    }
}

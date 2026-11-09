<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class StubAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('user_id', (int) $request->header('X-User-Id', 1));
        $request->attributes->set('user_name', $request->header('X-User-Name', 'User Dummy'));

        return $next($request);
    }
}

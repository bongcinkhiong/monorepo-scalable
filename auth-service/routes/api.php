<?php

use App\Http\Controllers\AuthController;
use App\Http\Middleware\JwtAuth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    try {
        DB::connection()->getPdo();
        return response()->json(['status' => 'ok']);
    } catch (\Throwable $e) {
        return response()->json(['status' => 'db_down'], 503)
            ->header('Retry-After', 10);
    }
});

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware(JwtAuth::class)->group(function () {
    Route::get('/me', [AuthController::class, 'me']);   // dipakai service lain untuk validasi token
    Route::post('/logout', [AuthController::class, 'logout']);
});

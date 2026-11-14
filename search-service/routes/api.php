<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SearchController;

Route::get('/health', function () {
    return response()->json([
        'service' => 'search-service',
        'status' => 'healthy',
    ]);
});

Route::get('/search', [SearchController::class, 'index']);

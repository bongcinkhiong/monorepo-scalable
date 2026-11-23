<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InteractionController;

Route::get('/health', function () {
    return response()->json([
        'service' => 'interaction-service',
        'status' => 'healthy',
    ]);
});

Route::prefix('poems/{poemId}')->group(function () {

    // Public endpoints
    Route::get('/stats', [InteractionController::class, 'stats']);
    Route::get('/comments', [InteractionController::class, 'comments']);

    // Authenticated endpoints
    Route::middleware('verify.auth')->group(function () {
        Route::post('/like', [InteractionController::class, 'like']);
        Route::delete('/like', [InteractionController::class, 'unlike']);
        Route::post('/comments', [InteractionController::class, 'storeComment']);
    });

});

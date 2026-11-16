<?php

use App\Http\Controllers\PoemController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => response()->json(['status' => 'ok', 'service' => 'puisi-service']));

// public
Route::get('/poems', [PoemController::class, 'index']);
Route::get('/poems/{id}', [PoemController::class, 'show']);
Route::get('/categories', fn () => response()->json(['data' => \App\Models\Poem::CATEGORIES]));

// Butuh login
Route::middleware('auth.stub')->group(function () {
    Route::post('/poems', [PoemController::class, 'store']);
    Route::put('/poems/{id}', [PoemController::class, 'update']);
    Route::delete('/poems/{id}', [PoemController::class, 'destroy']);
    Route::get('/my-poems', [PoemController::class, 'mine']);
});

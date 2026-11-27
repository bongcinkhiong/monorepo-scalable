<?php

use App\Http\Controllers\Api\TemplateController;
use App\Http\Controllers\Api\TtsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect('/api/health');
});

Route::get('/health', function () {
    return response()->json(['message' => 'OK']);
});

// ==============================================

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// TTS Endpoints
Route::get('/tts/status/circuit-breaker', [TtsController::class, 'status']);
Route::get('/tts/{poemId}', [TtsController::class, 'show'])->whereNumber('poemId');
Route::post('/tts/generate', [TtsController::class, 'generate']);

// Template Card Preview (On-the-fly streaming response)
Route::get('/card', [TemplateController::class, 'renderCard']);

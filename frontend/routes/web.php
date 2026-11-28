
<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PoemWebController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('poems.index'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

// Halaman publik
Route::get('/poems', [PoemWebController::class, 'index'])
    ->name('poems.index');

// Fitur yang membutuhkan login
Route::middleware('auth.token')->group(function () {
    Route::get('/dashboard', fn () => redirect()->route('poems.index'))
        ->name('dashboard');

    Route::post('/logout', [AuthController::class, 'logout'])
        ->name('logout');

    Route::get('/my-poems', [PoemWebController::class, 'mine'])
        ->name('poems.mine');

    Route::get('/poems/create', [PoemWebController::class, 'create'])
        ->name('poems.create');

    Route::post('/poems', [PoemWebController::class, 'store'])
        ->name('poems.store');

    Route::get('/poems/{id}/edit', [PoemWebController::class, 'edit'])
        ->whereNumber('id')
        ->name('poems.edit');

    Route::put('/poems/{id}', [PoemWebController::class, 'update'])
        ->whereNumber('id')
        ->name('poems.update');

    Route::delete('/poems/{id}', [PoemWebController::class, 'destroy'])
        ->whereNumber('id')
        ->name('poems.destroy');

    Route::post('/poems/{id}/like', [PoemWebController::class, 'like'])
        ->whereNumber('id')
        ->name('poems.like');

    Route::delete('/poems/{id}/like', [PoemWebController::class, 'unlike'])
        ->whereNumber('id')
        ->name('poems.unlike');

    Route::post('/poems/{id}/comments', [PoemWebController::class, 'comment'])
        ->whereNumber('id')
        ->name('poems.comment');
        
});

// TTS dapat digunakan tanpa login untuk puisi publik
Route::post('/poems/{id}/tts', [PoemWebController::class, 'tts'])
    ->whereNumber('id')
    ->name('poems.tts');

Route::get('/poems/{id}', [PoemWebController::class, 'show'])
    ->whereNumber('id')
    ->name('poems.show');

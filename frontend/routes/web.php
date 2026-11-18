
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

Route::get('/poems/{id}', [PoemWebController::class, 'show'])
    ->name('poems.show');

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
        ->name('poems.edit');

    Route::put('/poems/{id}', [PoemWebController::class, 'update'])
        ->name('poems.update');

    Route::delete('/poems/{id}', [PoemWebController::class, 'destroy'])
        ->name('poems.destroy');

    Route::post('/poems/{id}/like', [PoemWebController::class, 'like'])
        ->name('poems.like');

    Route::delete('/poems/{id}/like', [PoemWebController::class, 'unlike'])
        ->name('poems.unlike');

    Route::post('/poems/{id}/comments', [PoemWebController::class, 'comment'])
        ->name('poems.comment');
});

<?php
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use App\Http\Controllers\PoemController;
use Illuminate\Support\Facades\Route;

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

Route::get('/health', function () {
    $checks = [];

    try { DB::connection()->getPdo(); $checks['database'] = 'ok'; }
    catch (\Throwable $e) { $checks['database'] = 'down'; }

    try { Cache::put('health:ping', 1, 10); $checks['redis'] = 'ok'; }
    catch (\Throwable $e) { $checks['redis'] = 'down'; }

    try {
        $cfg = config('services.rabbitmq');
        $c = new \PhpAmqpLib\Connection\AMQPStreamConnection(
            $cfg['host'], $cfg['port'], $cfg['user'], $cfg['password'],
            '/', false, 'AMQPLAIN', null, 'en_US', 1.0, 1.0
        );
        $c->close();
        $checks['rabbitmq'] = 'ok';
    } catch (\Throwable $e) { $checks['rabbitmq'] = 'down'; }

    // database mati = tidak bisa melayani (503). Redis/RabbitMQ mati = jalan tapi menurun (200 degraded)
    $status = $checks['database'] === 'down' ? 503 : 200;
    $overall = in_array('down', $checks, true) ? ($status === 503 ? 'down' : 'degraded') : 'ok';

    return response()->json(['status' => $overall, 'service' => 'puisi-service', 'checks' => $checks], $status);
});

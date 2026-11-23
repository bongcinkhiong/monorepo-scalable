<?php

namespace App\Console\Commands;

use App\Models\AudioSynthesis;
use App\Services\TtsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

class ConsumePoemEvents extends Command
{
    protected $signature = 'rabbitmq:consume-poems';

    protected $description = 'Consume poem events from RabbitMQ to generate or update TTS synthesis';

    public function handle(TtsService $ttsService): int
    {
        $connection = null;
        $channel = null;

        try {
            $config = config('services.rabbitmq');

            $connection = new AMQPStreamConnection(
                $config['host'],
                (int) $config['port'],
                $config['user'],
                $config['password'],
                $config['vhost'] ?? '/'
            );

            $channel = $connection->channel();

            $exchange = $config['exchange'] ?? 'poem.events';
            $queue = $config['queue'] ?? 'tts_poem_queue';

            $channel->exchange_declare(
                $exchange,
                'topic',
                false,
                true,
                false
            );

            $channel->queue_declare(
                $queue,
                false,
                true,
                false,
                false
            );

            $channel->queue_bind($queue, $exchange, 'poem.*');
            $channel->basic_qos(null, 1, null);

            $this->info('TTS RabbitMQ Consumer aktif.');
            $this->info("Exchange: {$exchange}");
            $this->info("Queue: {$queue}");

            $callback = function (AMQPMessage $message) use ($ttsService) {
                try {
                    $data = json_decode(
                        $message->getBody(),
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );

                    if (!is_array($data)) {
                        throw new \UnexpectedValueException('Payload event harus berformat JSON object.');
                    }

                    $event = $data['event'] ?? $message->getRoutingKey();
                    $poemId = $data['poem_id'] ?? null;

                    if (!$poemId) {
                        throw new \UnexpectedValueException('poem_id tidak ditemukan pada payload event.');
                    }

                    $this->info("Menerima event [{$event}] untuk poem_id: {$poemId}");

                    if ($event === 'poem.deleted') {
                        // Hapus record sintesis audio
                        AudioSynthesis::where('poem_id', $poemId)->delete();
                        $this->info("Audio synthesis dihapus untuk poem_id: {$poemId}");
                    } elseif (in_array($event, ['poem.created', 'poem.updated'], true)) {
                        // Jika status bukan published, tidak perlu pre-generate TTS
                        if (($data['status'] ?? null) !== 'published') {
                            $this->info("Status poem_id {$poemId} adalah '{$data['status']}', lewati generate audio.");
                        } else {
                            $body = $data['body'] ?? '';

                            if (empty($body)) {
                                throw new \UnexpectedValueException('body kosong pada event.');
                            }

                            $fullText = "{$body}";

                            // Jika event adalah update, bersihkan rekaman audio lama terlebih dahulu agar di-regenerate
                            if ($event === 'poem.updated') {
                                AudioSynthesis::where('poem_id', $poemId)->delete();
                                $this->info("Membersihkan cache audio lama karena poem di-update.");
                            }

                            $result = $ttsService->generate((int) $poemId, $fullText);

                            if ($result['success']) {
                                $this->info("Berhasil generate audio untuk poem_id {$poemId} via provider [{$result['record']->provider}]. File: {$result['file_name']}");
                            } else {
                                $this->error("Gagal generate audio untuk poem_id {$poemId}: " . ($result['error'] ?? 'Unknown error'));
                            }
                        }
                    }

                    $message->ack();
                } catch (Throwable $e) {
                    $this->error("Gagal memproses pesan: {$e->getMessage()}");
                    Log::error("RabbitMQ TTS consumer error: {$e->getMessage()}", [
                        'trace' => $e->getTraceAsString(),
                    ]);

                    // Nack pesan tanpa re-queue agar tidak looping error tak berujung
                    $message->nack(false);
                }
            };

            $channel->basic_consume(
                $queue,
                '',
                false,
                false,
                false,
                false,
                $callback
            );

            while ($channel->is_consuming()) {
                $channel->wait();
            }

            return Command::SUCCESS;
        } catch (Throwable $e) {
            $this->error("Koneksi RabbitMQ gagal: {$e->getMessage()}");
            Log::error("Koneksi RabbitMQ gagal: {$e->getMessage()}");
            return Command::FAILURE;
        } finally {
            if ($channel !== null) {
                $channel->close();
            }
            if ($connection !== null) {
                $connection->close();
            }
        }
    }
}


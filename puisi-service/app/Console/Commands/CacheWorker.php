<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

class CacheWorker extends Command
{
    protected $signature = 'cache:worker';
    protected $description = 'Consumer RabbitMQ: invalidasi cache Redis saat ada event puisi';

    private const QUEUE = 'cache.invalidator';
    private const DLX = 'poem.events.dlx';
    private const DLQ = 'cache.invalidator.dlq';
    private const MAX_RETRY = 3;

    public function handle(): int
    {
        $cfg = config('services.rabbitmq');

        while (true) {
            try {
                $conn = new AMQPStreamConnection(
                    $cfg['host'],
                    $cfg['port'],
                    $cfg['user'],
                    $cfg['password']
                );
                $ch = $conn->channel();

                // exchange utama + dead-letter
                $ch->exchange_declare($cfg['exchange'], 'topic', false, true, false);
                $ch->exchange_declare(self::DLX, 'fanout', false, true, false);
                $ch->queue_declare(self::DLQ, false, true, false, false);
                $ch->queue_bind(self::DLQ, self::DLX);

                // queue worker ini (queue sendiri, bind ke poem.*)
                $ch->queue_declare(self::QUEUE, false, true, false, false, false, new \PhpAmqpLib\Wire\AMQPTable([
                    'x-dead-letter-exchange' => self::DLX,
                ]));
                $ch->queue_bind(self::QUEUE, $cfg['exchange'], 'poem.*');

                $ch->basic_qos(null, 1, null);
                $ch->basic_consume(self::QUEUE, '', false, false, false, false, function (AMQPMessage $msg) use ($ch) {
                    $this->process($msg, $ch);
                });

                $this->info('Worker aktif, menunggu event di queue ' . self::QUEUE . ' ...');

                while ($ch->is_consuming()) {
                    $ch->wait();
                }
            } catch (Throwable $e) {
                Log::error('CacheWorker koneksi putus: ' . $e->getMessage());
                $this->error('Koneksi putus, coba lagi 5 detik: ' . $e->getMessage());
                sleep(5);
            }
        }
    }

    private function process($msg): void
    {
        $ch  = $msg->delivery_info['channel'];
        $tag = $msg->delivery_info['delivery_tag'];

        // 1) pesan rusak -> DLQ (percuma dicoba ulang)
        try {
            $data = json_decode($msg->body, true, 512, JSON_THROW_ON_ERROR);
            $id = $data['poem_id'] ?? null;
            if (!$id) {
                throw new \InvalidArgumentException('poem_id tidak ada di payload');
            }
        } catch (Throwable $e) {
            Log::error('CacheWorker pesan rusak: ' . $e->getMessage());
            $this->error('Dipindah ke DLQ: ' . $e->getMessage());
            $ch->basic_nack($tag, false, false);
            return;
        }

        // 2) Redis bermasalah -> kembalikan ke queue, coba lagi nanti
        try {
            Cache::forget("poem:{$id}");
            Cache::increment('poems:list:version');
            $this->line(sprintf('[%s] cache dibersihkan untuk poem %d', $data['event'] ?? '?', $id));
            $ch->basic_ack($tag);
        } catch (Throwable $e) {
            Log::warning('CacheWorker: Redis bermasalah, pesan dikembalikan: ' . $e->getMessage());
            $this->error('Redis bermasalah, coba lagi 3 detik...');
            sleep(3);
            $ch->basic_nack($tag, false, true); // requeue = true
        }
    }

    private function retryOrDeadLetter(AMQPMessage $msg, Throwable $e, $ch, $tag): void
    {
        $attempt = 1;
        if ($msg->get_properties() && isset($msg->get_properties()['application_headers'])) {
            $native = $msg->get('application_headers')->getNativeData();
            $attempt = (int) ($native['x-attempt'] ?? 0) + 1;
        }

        Log::error("CacheWorker gagal (percobaan {$attempt}): " . $e->getMessage());

        if ($attempt >= self::MAX_RETRY) {
            $ch->basic_nack($tag, false, false); // requeue=false -> masuk DLQ
            $this->error('Dipindah ke DLQ: ' . $e->getMessage());
            return;
        }

        $retry = new AMQPMessage($msg->getBody(), [
            'content_type' => 'application/json',
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            'application_headers' => new \PhpAmqpLib\Wire\AMQPTable(['x-attempt' => $attempt]),
        ]);
        $ch->basic_publish($retry, '', self::QUEUE);
        $ch->basic_ack($tag);
    }
}

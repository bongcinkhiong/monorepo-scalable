<?php

namespace App\Console\Commands;

use App\Models\Outbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

class OutboxRelay extends Command
{
    protected $signature = 'outbox:relay {--once : proses sekali lalu berhenti}';
    protected $description = 'Kirim event dari tabel outbox ke RabbitMQ (publisher confirm + retry)';

    private const BATCH = 50;
    private const MAX_ATTEMPTS = 20;

    public function handle(): int
    {
        $this->info('Outbox relay aktif.');

        while (true) {
            $sent = $this->drain();
            if ($this->option('once')) {
                return self::SUCCESS;
            }
            if ($sent === 0) {
                sleep(1);
            }
        }
    }

    private function drain(): int
    {
        $rows = Outbox::whereNull('published_at')
            ->whereNull('failed_at')
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();

        if ($rows->isEmpty()) {
            return 0;
        }

        if ($rows->first()->available_at->isFuture()) {
            return 0;
        }

        $cfg = config('services.rabbitmq');

        try {
            $conn = new AMQPStreamConnection(
                $cfg['host'],
                $cfg['port'],
                $cfg['user'],
                $cfg['password'],
                '/',
                false,
                'AMQPLAIN',
                null,
                'en_US',
                3.0,
                3.0
            );
            $ch = $conn->channel();
            $ch->exchange_declare($cfg['exchange'], 'topic', false, true, false);
            $ch->confirm_select(); // publisher confirm
        }  catch (Throwable $e) {
            $this->retryLater($rows->first(), $e);
            return 0;
        } 

        $sent = 0;
        foreach ($rows as $row) {
            try {
                $msg = new AMQPMessage(json_encode($row->payload), [
                    'content_type'  => 'application/json',
                    'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                    'message_id'    => (string) $row->id, // bantu deduplikasi di consumer
                ]);
                $ch->basic_publish($msg, $cfg['exchange'], $row->event);
                $ch->wait_for_pending_acks(5); // tunggu konfirmasi broker

                $row->update(['published_at' => now(), 'last_error' => null]);
                $this->line("[terkirim] #{$row->id} {$row->event}");
                $sent++;
            } catch (Throwable $e) {
                $this->retryLater($row, $e);
                break; // jaga urutan event
            }
        }

        try {
            $ch->close();
            $conn->close();
        } catch (Throwable $e) {
        }

        return $sent;
    }

    private function retryLater(Outbox $row, Throwable $e): void
    {
        $attempts = $row->attempts + 1;
        $dead = $attempts >= self::MAX_ATTEMPTS;

        $row->update([
            'attempts'     => $attempts,
            'last_error'   => mb_substr($e->getMessage(), 0, 500),
            'available_at' => now()->addSeconds(min(30, 2 ** $attempts)), // backoff, maksimal 30 detik
            'failed_at'    => $dead ? now() : null,
        ]);

        Log::warning("Outbox #{$row->id} gagal (percobaan {$attempts}): " . $e->getMessage());
        $this->error("[retry {$attempts}] #{$row->id}: " . $e->getMessage());
    }
}

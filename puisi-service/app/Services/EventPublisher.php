<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

class EventPublisher
{
    public static function publish(string $routingKey, array $payload): bool
    {
        $cfg = config('services.rabbitmq');

        try {
            $conn = new AMQPStreamConnection(
                $cfg['host'], $cfg['port'], $cfg['user'], $cfg['password'],
                '/', false, 'AMQPLAIN', null, 'en_US', 3.0, 3.0
            );
            $ch = $conn->channel();

            $ch->exchange_declare($cfg['exchange'], 'topic', false, true, false);

            $msg = new AMQPMessage(
                json_encode($payload + [
                    'event'       => $routingKey,
                    'occurred_at' => now()->toIso8601String(),
                ]),
                [
                    'content_type'  => 'application/json',
                    'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                ]
            );

            $ch->basic_publish($msg, $cfg['exchange'], $routingKey);

            $ch->close();
            $conn->close();

            return true;
        } catch (Throwable $e) {
            // RabbitMQ mati tidak boleh menggagalkan request user
            Log::error("Gagal publish {$routingKey}: " . $e->getMessage());
            return false;
        }
    }
}

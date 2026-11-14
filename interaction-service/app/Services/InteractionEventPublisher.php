<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

class InteractionEventPublisher
{
    public function publish(string $routingKey, array $payload): bool
    {
        $connection = null;
        $channel = null;

        try {
            $config = config('services.rabbitmq');

            $connection = new AMQPStreamConnection(
                $config['host'],
                (int) $config['port'],
                $config['user'],
                $config['password']
            );

            $channel = $connection->channel();

            $exchange = $config['exchange'];

            $channel->exchange_declare(
                $exchange,
                'topic',
                false,
                true,
                false
            );

            $payload['event'] = $routingKey;
            $payload['occurred_at'] = now()->toISOString();

            $message = new AMQPMessage(
                json_encode($payload, JSON_THROW_ON_ERROR),
                [
                    'content_type' => 'application/json',
                    'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                ]
            );

            $channel->basic_publish($message, $exchange, $routingKey);

            return true;

        } catch (Throwable $e) {
            Log::error('Interaction event publishing failed', [
                'routing_key' => $routingKey,
                'error' => $e->getMessage(),
            ]);

            return false;

        } finally {
            if ($channel !== null && $channel->is_open()) {
                $channel->close();
            }

            if ($connection !== null && $connection->isConnected()) {
                $connection->close();
            }
        }
    }
}

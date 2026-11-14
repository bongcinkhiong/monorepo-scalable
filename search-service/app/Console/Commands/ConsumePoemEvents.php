<?php

namespace App\Console\Commands;

use App\Models\PoemIndex;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

class ConsumePoemEvents extends Command
{
    protected $signature = 'rabbitmq:consume-poems';

    protected $description = 'Consume poem events from RabbitMQ for Search Service';

    public function handle(): int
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
            $queue = $config['queue'];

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

            $this->info('Search Consumer aktif.');
            $this->info("Exchange: {$exchange}");
            $this->info("Queue: {$queue}");

            $callback = function (AMQPMessage $message) {
                try {
                    $data = json_decode(
                        $message->getBody(),
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );

                    if (!is_array($data)) {
                        throw new \UnexpectedValueException(
                            'Event payload must be a JSON object.'
                        );
                    }

                    $event = $data['event'] ?? $message->getRoutingKey();
                    $poemId = $data['poem_id'] ?? null;

                    if (!$poemId) {
                        throw new \UnexpectedValueException(
                            'Missing poem_id in event payload.'
                        );
                    }

                    if ($event === 'poem.deleted') {
                        PoemIndex::where('poem_id', $poemId)->delete();
                        $this->info("Deleted poem index: {$poemId}");
                    } elseif (in_array($event, [
                        'poem.created',
                        'poem.updated',
                    ], true)) {
                        if (($data['status'] ?? null) !== 'published') {
                            PoemIndex::where('poem_id', $poemId)->delete();
                            $this->info("Removed unpublished poem: {$poemId}");
                        } else {
                            foreach (['title', 'body'] as $field) {
                                if (empty($data[$field])) {
                                    throw new \UnexpectedValueException(
                                        "Missing required field: {$field}"
                                    );
                                }
                            }

                            PoemIndex::updateOrCreate(
                                ['poem_id' => $poemId],
                                [
                                    'title' => $data['title'],
                                    'body' => $data['body'],
                                    'author_name' => $data['author_name'] ?? null,
                                    'category' => $data['category'] ?? null,
                                    'background' => $data['background'] ?? null,
                                ]
                            );

                            $this->info("Indexed poem: {$poemId}");
                        }
                    } else {
                        $this->warn("Ignored event: {$event}");
                    }

                    $message->ack();
                } catch (Throwable $e) {
                    Log::error('Search poem consumer failed', [
                        'error' => $e->getMessage(),
                        'routing_key' => $message->getRoutingKey(),
                    ]);

                    $this->error($e->getMessage());
                    $message->nack(false, false);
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

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('RabbitMQ error: ' . $e->getMessage());

            Log::error('Search RabbitMQ connection failed', [
                'error' => $e->getMessage(),
            ]);

            return self::FAILURE;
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

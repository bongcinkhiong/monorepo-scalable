<?php

namespace App\Console\Commands;

use App\Models\PoemIndex;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

class ConsumeInteractionEvents extends Command
{
    protected $signature = 'rabbitmq:consume-interactions';

    protected $description = 'Consume Like and Comment events for Search Service';

    public function handle(): int
    {
        $connection = null;
        $channel = null;

        try {
            $config = config('services.interaction_rabbitmq');

            $connection = new AMQPStreamConnection(
                $config['host'],
                $config['port'],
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

            $channel->queue_bind($queue, $exchange, 'interaction.like.created');
            $channel->queue_bind($queue, $exchange, 'interaction.like.deleted');
            $channel->queue_bind($queue, $exchange, 'interaction.comment.created');

            $channel->basic_qos(null, 1, null);

            $this->info('Search Interaction Consumer aktif.');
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
                        throw new \UnexpectedValueException('Invalid event payload.');
                    }

                    $event = $data['event'] ?? $message->getRoutingKey();
                    $poemId = $data['poem_id'] ?? null;

                    $allowedEvents = [
                        'interaction.like.created',
                        'interaction.like.deleted',
                        'interaction.comment.created',
                    ];

                    if (!in_array($event, $allowedEvents, true)) {
                        throw new \UnexpectedValueException('Unsupported interaction event.');
                    }

                    if (
                        !$poemId ||
                        !isset($data['like_count'], $data['comment_count']) ||
                        !is_numeric($data['like_count']) ||
                        !is_numeric($data['comment_count'])
                    ) {
                        throw new \UnexpectedValueException('Invalid interaction statistics.');
                    }

                    $updated = PoemIndex::where('poem_id', $poemId)->update([
                        'like_count' => max(0, (int) $data['like_count']),
                        'comment_count' => max(0, (int) $data['comment_count']),
                    ]);

                    if ($updated > 0) {
                        $this->info("Updated interaction stats for poem {$poemId}: {$event}");
                    } else {
                        $this->warn("Poem {$poemId} not found in Search index.");
                    }

                    $message->ack();

                } catch (Throwable $e) {
                    Log::error('Search interaction consumer failed', [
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

            Log::error('Search Interaction RabbitMQ connection failed', [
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

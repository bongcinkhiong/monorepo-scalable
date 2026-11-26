<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Outbox extends Model
{
    protected $table = 'outbox_events';
    protected $guarded = [];
    protected $casts = [
    'payload'      => 'array',
    'available_at' => 'datetime',
    'published_at' => 'datetime',
    'failed_at'    => 'datetime',
];

    public static function record(string $event, array $payload): self
    {
        return self::create([
            'event'        => $event,
            'payload'      => $payload + [
                'event'       => $event,
                'occurred_at' => now()->toIso8601String(),
            ],
            'available_at' => now(),
        ]);
    }
}

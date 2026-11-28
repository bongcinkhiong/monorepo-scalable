<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AudioSynthesis extends Model
{
    use HasFactory;

    protected $fillable = [
        'poem_id',
        'content_hash',
        'voice',
        'provider',
        'file_path',
        'status',
        'needs_upgrade',
        'upgrade_attempts',
        'upgraded_at',
        'error_message',
    ];

    protected $casts = [
        'needs_upgrade' => 'boolean',
        'upgrade_attempts' => 'integer',
        'upgraded_at' => 'datetime',
    ];
}

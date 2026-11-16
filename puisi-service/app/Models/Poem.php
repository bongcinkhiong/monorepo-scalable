<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Poem extends Model
{
    protected $fillable = ['user_id', 'author_name', 'title', 'body', 'background', 'category', 'status'];
    public const CATEGORIES = ['sedih', 'komedi', 'cinta', 'alam', 'motivasi', 'religi', 'lainnya'];
    protected $appends = ['card_url'];

    public function getCardUrlAttribute(): ?string
    {
        $base = config('services.card.url');
        if (!$base) {
            return null;
        }

        $params = array_filter([
            'judul'   => $this->title,
            'penulis' => $this->author_name,
            'bait' => \Illuminate\Support\Str::limit($this->body, 150, ''),
            'bg'      => $this->background,
        ], fn ($v) => $v !== null && $v !== '');

        return rtrim($base, '/') . '/api/card?' . http_build_query($params);
    }
}

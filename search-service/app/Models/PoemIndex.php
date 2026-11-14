<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PoemIndex extends Model
{
    protected $table = 'poem_index';

    protected $fillable = [
        'poem_id',
        'title',
        'body',
        'author_name',
        'category',
        'background',
        'like_count',
        'comment_count',
    ];

    protected function casts(): array
    {
        return [
            'poem_id' => 'integer',
            'like_count' => 'integer',
            'comment_count' => 'integer',
        ];
    }
}

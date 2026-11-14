<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('poem_indices', 'poem_index');
    }

    public function down(): void
    {
        Schema::rename('poem_index', 'poem_indices');
    }
};

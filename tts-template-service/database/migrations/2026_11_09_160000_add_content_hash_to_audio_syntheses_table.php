<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audio_syntheses', function (Blueprint $table) {
            $table->string('content_hash', 64)->nullable()->index()->after('poem_id');
        });
    }

    public function down(): void
    {
        Schema::table('audio_syntheses', function (Blueprint $table) {
            $table->dropIndex(['content_hash']);
            $table->dropColumn('content_hash');
        });
    }
};

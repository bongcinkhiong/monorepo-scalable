<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('audio_syntheses', function (Blueprint $table) {
            $table->string('provider')->default('local')->after('voice'); // elevenlabs, local
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audio_syntheses', function (Blueprint $table) {
            $table->dropColumn('provider');
        });
    }
};

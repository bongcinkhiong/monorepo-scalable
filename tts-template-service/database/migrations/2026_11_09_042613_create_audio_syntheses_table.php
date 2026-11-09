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
        Schema::create('audio_syntheses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('poem_id')->index();
            $table->string('voice')->default('id-ID-ArdiNeural');
            $table->string('file_path')->nullable();
            $table->string('status')->default('completed'); // pending, processing, completed, failed
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audio_syntheses');
    }
};

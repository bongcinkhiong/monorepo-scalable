<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audio_syntheses', function (Blueprint $table) {
            $table->boolean('needs_upgrade')->default(false)->index()->after('status');
            $table->unsignedInteger('upgrade_attempts')->default(0)->after('needs_upgrade');
            $table->timestamp('upgraded_at')->nullable()->after('upgrade_attempts');
        });
    }

    public function down(): void
    {
        Schema::table('audio_syntheses', function (Blueprint $table) {
            $table->dropIndex(['needs_upgrade']);
            $table->dropColumn(['needs_upgrade', 'upgrade_attempts', 'upgraded_at']);
        });
    }
};

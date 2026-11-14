
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('poem_indices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('poem_id')->unique();
            $table->string('title');
            $table->longText('body');
            $table->string('author_name')->nullable();
            $table->string('category')->nullable();
            $table->string('background')->nullable();
            $table->unsignedInteger('like_count')->default(0);
            $table->unsignedInteger('comment_count')->default(0);
            $table->timestamps();

            $table->index('category');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poem_indices');
    }
};

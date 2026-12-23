<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->onDelete('cascade');
            $table->string('api_endpoint')->nullable();
            $table->text('api_key')->nullable();
            $table->string('model')->nullable();
            $table->unsignedSmallInteger('timeout')->nullable();
            $table->unsignedSmallInteger('max_tokens')->nullable();
            $table->decimal('temperature', 3, 2)->nullable();
            $table->unsignedSmallInteger('daily_message_limit')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_settings');
    }
};

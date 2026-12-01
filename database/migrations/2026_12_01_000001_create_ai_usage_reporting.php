<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ai_administration_settings', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->json('settings');
            $table->timestamps();
        });
        Schema::create('ai_usage_events', function (Blueprint $table) {
            $table->id();
            $table->string('feature', 100);
            $table->string('provider', 120);
            $table->string('model', 255);
            $table->boolean('is_fallback');
            $table->boolean('succeeded');
            $table->unsignedBigInteger('input_tokens')->nullable();
            $table->unsignedBigInteger('output_tokens')->nullable();
            $table->unsignedBigInteger('total_tokens')->nullable();
            $table->decimal('estimated_usd', 18, 8)->nullable();
            $table->unsignedBigInteger('duration_ms');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_events');
        Schema::dropIfExists('ai_administration_settings');
    }
};

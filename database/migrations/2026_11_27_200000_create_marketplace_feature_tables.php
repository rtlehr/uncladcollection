<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_features', function (Blueprint $table): void {
            $table->string('feature', 80)->primary();
            $table->boolean('enabled');
            $table->timestamps();
        });
        Schema::create('marketplace_feature_changes', function (Blueprint $table): void {
            $table->id();
            $table->string('feature', 80);
            $table->boolean('previous_enabled');
            $table->boolean('enabled');
            $table->unsignedBigInteger('actor_id');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_feature_changes');
        Schema::dropIfExists('marketplace_features');
    }
};

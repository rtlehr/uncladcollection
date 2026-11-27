<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('marketplace_custom_presets', function (Blueprint $table): void {
            $table->id();
            $table->string('label', 120)->unique();
            $table->string('description', 500)->default('');
            $table->json('enabled');
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('marketplace_custom_presets');
    }
};

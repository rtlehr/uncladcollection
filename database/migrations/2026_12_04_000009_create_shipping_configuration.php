<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('shipping_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('shipping_zone_states', function (Blueprint $table) {
            $table->foreignId('shipping_zone_id')->constrained()->cascadeOnDelete();
            $table->string('state_code', 2)->primary();
        });
        Schema::create('shipping_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('shipping_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipping_zone_id')->constrained()->restrictOnDelete();
            $table->foreignId('shipping_profile_id')->constrained()->restrictOnDelete();
            $table->string('method_code', 50);
            $table->string('name', 120);
            $table->unsignedInteger('base_cents')->default(0);
            $table->unsignedInteger('per_item_cents')->default(0);
            $table->unsignedInteger('free_threshold_cents')->nullable();
            $table->unsignedSmallInteger('min_business_days')->nullable();
            $table->unsignedSmallInteger('max_business_days')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['shipping_zone_id', 'shipping_profile_id', 'method_code'], 'shipping_rate_method_unique');
        });
        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('shipping_profile_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropConstrainedForeignId('shipping_profile_id'));
        Schema::dropIfExists('shipping_rates');
        Schema::dropIfExists('shipping_profiles');
        Schema::dropIfExists('shipping_zone_states');
        Schema::dropIfExists('shipping_zones');
    }
};

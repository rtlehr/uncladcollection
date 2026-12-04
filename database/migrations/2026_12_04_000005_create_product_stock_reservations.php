<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('product_variants', fn (Blueprint $table) => $table->unsignedInteger('reserved_quantity')->default(0));
        Schema::create('product_stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('status', 16)->default('reserved');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'product_variant_id']);
            $table->index(['product_variant_id', 'status']);
        });
    }

    public function down(): void
    {
        // Rolling back with open reservations would make stock available twice.
        if (\Illuminate\Support\Facades\DB::table('product_stock_reservations')->where('status', 'reserved')->exists()) {
            throw new \RuntimeException('Resolve open inventory reservations before rolling back.');
        }
        Schema::dropIfExists('product_stock_reservations');
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn('reserved_quantity'));
    }
};

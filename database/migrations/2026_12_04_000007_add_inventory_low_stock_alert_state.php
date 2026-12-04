<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('product_variants', fn (Blueprint $table) => $table->boolean('low_stock_alerted')->default(false)); }
    public function down(): void { Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn('low_stock_alerted')); }
};

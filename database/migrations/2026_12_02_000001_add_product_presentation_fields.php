<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->mediumText('description_html')->nullable();
            $table->text('product_specifications')->nullable();
        });
        Schema::table('asset_files', function (Blueprint $table) {
            $table->string('caption', 500)->nullable();
            $table->string('alt_text', 500)->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('asset_files', fn (Blueprint $table) => $table->dropColumn(['caption', 'alt_text']));
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn(['description_html', 'product_specifications']));
    }
};

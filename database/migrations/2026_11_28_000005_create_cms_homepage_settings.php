<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cms_homepage_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('public_page_id')->nullable()->constrained()->restrictOnDelete();
        });
        DB::table('cms_homepage_settings')->insert(['id' => 1, 'public_page_id' => null]);
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_homepage_settings');
    }
};

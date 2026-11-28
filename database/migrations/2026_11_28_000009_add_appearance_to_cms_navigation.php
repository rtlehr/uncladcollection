<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('cms_navigation', function (Blueprint $table) {
            $table->json('draft_appearance')->nullable();
            $table->json('published_appearance')->nullable();
        });
    }
    public function down(): void {
        Schema::table('cms_navigation', function (Blueprint $table) {
            $table->dropColumn(['draft_appearance','published_appearance']);
        });
    }
};

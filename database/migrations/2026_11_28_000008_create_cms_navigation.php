<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::create('cms_navigation', function (Blueprint $table) {
            $table->id(); $table->json('draft'); $table->json('published')->nullable();
            $table->boolean('active')->default(false); $table->unsignedBigInteger('revision')->default(0);
        });
        DB::table('cms_navigation')->insert(['id'=>1,'draft'=>'[]']);
    }
    public function down(): void { Schema::dropIfExists('cms_navigation'); }
};

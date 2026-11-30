<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('cms_documents', function (Blueprint $table) {
            $table->id(); $table->uuid('public_id')->unique();
            $table->string('title',200); $table->text('description')->nullable(); $table->string('category',100)->nullable();
            $table->string('thumbnail_url',2048)->nullable(); $table->string('path'); $table->string('filename'); $table->string('extension',10); $table->unsignedBigInteger('size');
            $table->boolean('enabled')->default(false); $table->string('access',20)->default('public');
            $table->unsignedBigInteger('download_count')->default(0); $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('cms_documents'); }
};

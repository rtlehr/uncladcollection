<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('cms_form_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cms_form_submission_id')->constrained()->restrictOnDelete();
            $table->uuid('field_id');
            $table->string('name');
            $table->string('path')->unique();
            $table->unsignedBigInteger('size');
            $table->string('mime',100);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('cms_form_attachments'); }
};

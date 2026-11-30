<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('cms_template_categories', function (Blueprint $table) {
            $table->id(); $table->string('name',80)->unique();
        });
        Schema::table('cms_templates', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->constrained('cms_template_categories')->nullOnDelete();
            $table->json('tags')->nullable();
            $table->foreignId('thumbnail_media_id')->nullable()->constrained('cms_media')->nullOnDelete();
        });
        Schema::create('cms_template_favorites', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('template_key',100); $table->primary(['user_id','template_key']);
        });
        Schema::create('cms_template_usage', function (Blueprint $table) {
            $table->string('template_key',100)->primary(); $table->unsignedBigInteger('applications')->default(0);
        });
    }
    public function down(): void {
        Schema::dropIfExists('cms_template_usage'); Schema::dropIfExists('cms_template_favorites');
        Schema::table('cms_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('thumbnail_media_id'); $table->dropConstrainedForeignId('category_id'); $table->dropColumn('tags');
        });
        Schema::dropIfExists('cms_template_categories');
    }
};

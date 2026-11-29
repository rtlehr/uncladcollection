<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cms_forms', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('name', 150);
            $table->unsignedInteger('revision')->default(0);
            $table->unsignedInteger('published_revision')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
        Schema::create('cms_form_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cms_form_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->json('definition');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['cms_form_id', 'revision']);
        });
        Schema::create('cms_form_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cms_form_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('answers');
            $table->timestamps();
        });
        foreach (['manage_cms_forms'=>'Manage Forms','publish_cms_forms'=>'Publish Forms','view_cms_form_submissions'=>'View Form Submissions'] as $name=>$label) {
            $permission = \App\Models\Permission::firstOrCreate(['name'=>$name], ['label'=>$label,'group_name'=>'Content','description'=>$label.'.','is_system'=>true,'is_locked'=>true]);
            $admin = \App\Models\Role::where('name','admin')->first();
            if ($admin) $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }
    }
    public function down(): void
    {
        Schema::dropIfExists('cms_form_submissions');
        Schema::dropIfExists('cms_form_versions');
        Schema::dropIfExists('cms_forms');
        DB::table('permissions')->whereIn('name',['manage_cms_forms','publish_cms_forms','view_cms_form_submissions'])->delete();
    }
};

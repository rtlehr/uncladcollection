<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::table('cms_form_submissions', function(Blueprint $table){
            $table->string('status',20)->default('new')->index();
            $table->timestamp('read_at')->nullable();
        });
        Schema::create('cms_form_submission_notes', function(Blueprint $table){
            $table->id();
            $table->foreignId('cms_form_submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });
        foreach (['manage_cms_form_submissions'=>'Manage Form Submissions','export_cms_form_submissions'=>'Export Form Submissions'] as $name=>$label) {
            $permission=\App\Models\Permission::firstOrCreate(['name'=>$name],['label'=>$label,'group_name'=>'Content','description'=>$label.'.','is_system'=>true,'is_locked'=>true]);
            if ($admin=\App\Models\Role::where('name','admin')->first()) $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }
    }
    public function down(): void {
        Schema::dropIfExists('cms_form_submission_notes');
        Schema::table('cms_form_submissions',function(Blueprint $table){$table->dropIndex(['status']);$table->dropColumn(['status','read_at']);});
        DB::table('permissions')->whereIn('name',['manage_cms_form_submissions','export_cms_form_submissions'])->delete();
    }
};

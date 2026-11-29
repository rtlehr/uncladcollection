<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::table('cms_forms',fn(Blueprint $t)=>$t->unsignedBigInteger('accepted_submissions')->default(0));
        DB::table('cms_form_versions')->join('cms_form_submissions','cms_form_submissions.cms_form_version_id','=','cms_form_versions.id')
            ->selectRaw('cms_form_versions.cms_form_id as form_id, count(*) as total')->groupBy('cms_form_versions.cms_form_id')->get()
            ->each(fn($row)=>DB::table('cms_forms')->where('id',$row->form_id)->update(['accepted_submissions'=>$row->total]));
    }
    public function down(): void { Schema::table('cms_forms',fn(Blueprint $t)=>$t->dropColumn('accepted_submissions')); }
};

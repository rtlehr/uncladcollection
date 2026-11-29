<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::table('cms_form_submissions',function(Blueprint $t){$t->foreignId('support_ticket_id')->nullable()->constrained()->nullOnDelete();});
  Schema::create('cms_form_delivery_attempts',function(Blueprint $t){$t->id();$t->foreignId('cms_form_submission_id')->constrained()->cascadeOnDelete();$t->string('kind',30);$t->string('status',20);$t->timestamps();});
 }
 public function down():void {Schema::dropIfExists('cms_form_delivery_attempts');Schema::table('cms_form_submissions',fn(Blueprint $t)=>$t->dropConstrainedForeignId('support_ticket_id'));}
};

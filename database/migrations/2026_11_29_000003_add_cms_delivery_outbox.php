<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('cms_form_delivery_attempts',function(Blueprint $t){$t->timestamp('next_attempt_at')->nullable();$t->index(['status','next_attempt_at'],'cms_delivery_due_index');});}
 public function down():void {Schema::table('cms_form_delivery_attempts',function(Blueprint $t){$t->dropIndex('cms_delivery_due_index');$t->dropColumn('next_attempt_at');});}
};

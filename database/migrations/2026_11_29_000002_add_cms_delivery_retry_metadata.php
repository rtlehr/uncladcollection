<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {Schema::table('cms_form_delivery_attempts',function(Blueprint $t){$t->string('recipient_key',64)->nullable();$t->unsignedTinyInteger('retry_count')->default(0);});}
 public function down():void {Schema::table('cms_form_delivery_attempts',fn(Blueprint $t)=>$t->dropColumn(['recipient_key','retry_count']));}
};

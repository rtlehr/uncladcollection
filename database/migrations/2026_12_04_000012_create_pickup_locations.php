<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('pickup_locations', function (Blueprint $table) {
            $table->id(); $table->string('name',120); $table->string('address',500); $table->string('hours',500)->nullable(); $table->text('instructions')->nullable(); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::table('assets', fn (Blueprint $table) => $table->boolean('pickup_enabled')->default(false));
    }
    public function down(): void {
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn('pickup_enabled'));
        Schema::dropIfExists('pickup_locations');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('inventory_reconciliation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 24);
            $table->string('result', 32);
            $table->timestamp('created_at');
            $table->index(['order_id', 'created_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('inventory_reconciliation_events');
    }
};

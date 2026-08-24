<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('gateway', 32);
            $table->string('gateway_transaction_id');
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3)->default('VND');
            $table->string('event_type', 48);
            $table->timestampTz('occurred_at')->nullable();
            $table->json('safe_metadata')->nullable();
            $table->timestampsTz();

            $table->unique(['gateway', 'gateway_transaction_id'], 'payment_events_gateway_transaction_unique');
            $table->index(['order_id', 'event_type'], 'payment_events_order_type_index');
        });

        Schema::create('payment_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_event_id')->unique('payment_exceptions_event_unique')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained('refunds')->nullOnDelete();
            $table->string('type', 64);
            $table->string('status', 32)->default('open');
            $table->text('reason');
            $table->string('resolution', 64)->nullable();
            $table->text('resolution_note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'type', 'created_at'], 'payment_exceptions_queue_index');
            $table->index('order_id', 'payment_exceptions_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_exceptions');
        Schema::dropIfExists('payment_events');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('return_requests')) {
            Schema::create('return_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->restrictOnDelete();
                $table->string('status', 24)->default('requested')->index();
                $table->string('reason', 1000);
                $table->string('resolution_note', 1000)->nullable();
                $table->string('return_carrier')->nullable();
                $table->string('return_tracking_number')->nullable();
                $table->timestamp('shipped_at')->nullable();
                $table->string('inspection_note', 1000)->nullable();
                $table->timestamp('received_at')->nullable();
                $table->timestamp('restocked_at')->nullable();
                $table->decimal('refund_amount', 15, 2)->default(0);
                $table->timestamp('refund_recorded_at')->nullable();
                $table->string('refund_reference')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('return_requests');
    }
};

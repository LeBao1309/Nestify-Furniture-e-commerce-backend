<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3)->default('VND');
            $table->string('status', 32);
            $table->text('reason')->nullable();
            $table->string('idempotency_key', 128);
            $table->char('request_fingerprint', 64);
            $table->string('external_reference')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('requested_at')->nullable();
            $table->timestampTz('processing_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestampsTz();

            $table->unique(['payment_id', 'idempotency_key'], 'refunds_payment_idempotency_unique');
            $table->index(['order_id', 'status'], 'refunds_order_status_index');
            $table->index(['status', 'requested_at'], 'refunds_status_requested_index');
            $table->index(['status', 'completed_at'], 'refunds_status_completed_index');
        });

        // Decision Log:
        // Legacy cumulative fields do not prove that money reached the customer.
        // Preserve that uncertainty instead of fabricating successful transfers.
        DB::table('payments')
            ->where('refunded_amount', '>', 0)
            ->orderBy('id')
            ->chunkById(200, function ($payments): void {
                foreach ($payments as $payment) {
                    $hasTransferEvidence = $payment->manual_refund_completed_at !== null
                        && $payment->manual_refund_reference !== null;
                    $status = $hasTransferEvidence ? 'succeeded' : 'legacy_unknown';
                    $requestedAt = $payment->refunded_at ?? $payment->updated_at ?? now();

                    DB::table('refunds')->insertOrIgnore([
                        'order_id' => $payment->order_id,
                        'payment_id' => $payment->id,
                        'amount' => $payment->refunded_amount,
                        'currency' => 'VND',
                        'status' => $status,
                        'reason' => 'Imported from legacy cumulative payment refund state',
                        'idempotency_key' => "legacy:payment:{$payment->id}:cumulative",
                        'request_fingerprint' => hash('sha256', implode('|', [$payment->id, $payment->refunded_amount, $status])),
                        'external_reference' => $hasTransferEvidence ? $payment->manual_refund_reference : null,
                        'requested_by' => null,
                        'completed_by' => $hasTransferEvidence ? $payment->manual_refund_completed_by : null,
                        'requested_at' => $requestedAt,
                        'processing_at' => null,
                        'completed_at' => $hasTransferEvidence ? $payment->manual_refund_completed_at : null,
                        'failed_at' => null,
                        'failure_reason' => null,
                        'created_at' => $requestedAt,
                        'updated_at' => $payment->updated_at ?? $requestedAt,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refund_payout_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refund_id')->unique('refund_payout_details_refund_unique')->constrained()->cascadeOnDelete();
            $table->string('bank_name', 120);
            $table->text('account_holder_name');
            $table->text('account_number');
            $table->char('account_number_last4', 4);
            $table->string('status', 32)->default('submitted');
            $table->text('correction_reason')->nullable();
            $table->timestampTz('submitted_at');
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('verified_at')->nullable();
            $table->foreignId('correction_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('correction_requested_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'submitted_at'], 'refund_payout_details_status_submitted_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE refund_payout_details ADD CONSTRAINT refund_payout_details_status_valid CHECK (status IN ('submitted','verified','correction_required'))");
            DB::statement("ALTER TABLE refund_payout_details ADD CONSTRAINT refund_payout_details_last4_valid CHECK (account_number_last4 ~ '^[0-9]{4}$')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_payout_details');
    }
};

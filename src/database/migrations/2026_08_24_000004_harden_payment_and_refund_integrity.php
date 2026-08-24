<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('gateway_order_code')->nullable()->after('gateway_transaction_id');
            $table->string('gateway_payment_link_id')->nullable()->after('gateway_order_code');
            $table->timestampTz('reconciled_at')->nullable()->after('paid_at')->index();
        });

        Schema::table('payment_events', function (Blueprint $table) {
            $table->string('gateway_transaction_reference')->nullable()->after('gateway_transaction_id');
            $table->string('gateway_payment_link_id')->nullable()->after('gateway_transaction_reference');
            $table->unsignedBigInteger('gateway_order_code')->nullable()->after('gateway_payment_link_id');
            $table->unique(['gateway', 'gateway_transaction_reference'], 'payment_events_gateway_reference_unique');
        });

        Schema::table('refunds', function (Blueprint $table) {
            $table->foreignId('failed_by')->nullable()->after('completed_by')->constrained('users')->nullOnDelete();
            $table->timestampTz('needs_review_at')->nullable()->after('failed_at');
        });

        // New tables have no unconstrained production history yet. Validate known
        // backfill inputs before adding PostgreSQL guards; SQLite tests receive the
        // equivalent application validation but do not support ALTER CHECK reliably.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_amount_positive CHECK (amount > 0)");
            DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_status_valid CHECK (status IN ('requested','processing','succeeded','failed','cancelled','needs_review','legacy_unknown'))");
            DB::statement('ALTER TABLE payment_events ADD CONSTRAINT payment_events_amount_nonnegative CHECK (amount >= 0)');
            DB::statement('ALTER TABLE voucher_user_counters ADD CONSTRAINT voucher_user_counters_used_nonnegative CHECK (used_count >= 0)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE voucher_user_counters DROP CONSTRAINT IF EXISTS voucher_user_counters_used_nonnegative');
            DB::statement('ALTER TABLE payment_events DROP CONSTRAINT IF EXISTS payment_events_amount_nonnegative');
            DB::statement('ALTER TABLE refunds DROP CONSTRAINT IF EXISTS refunds_status_valid');
            DB::statement('ALTER TABLE refunds DROP CONSTRAINT IF EXISTS refunds_amount_positive');
        }
        Schema::table('refunds', fn (Blueprint $table) => $table->dropConstrainedForeignId('failed_by'));
        Schema::table('refunds', fn (Blueprint $table) => $table->dropColumn('needs_review_at'));
        Schema::table('payment_events', function (Blueprint $table) {
            $table->dropUnique('payment_events_gateway_reference_unique');
            $table->dropColumn(['gateway_transaction_reference', 'gateway_payment_link_id', 'gateway_order_code']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['reconciled_at']);
            $table->dropColumn(['gateway_order_code', 'gateway_payment_link_id', 'reconciled_at']);
        });
    }
};

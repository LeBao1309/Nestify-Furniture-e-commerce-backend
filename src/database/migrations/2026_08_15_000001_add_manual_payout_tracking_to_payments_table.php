<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasColumn('payments', 'manual_refund_completed_at')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->timestamp('manual_refund_completed_at')->nullable()->after('refunded_amount');
                $table->index('manual_refund_completed_at');
            });
        }

        if (! Schema::hasColumn('payments', 'manual_refund_completed_by')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->foreignId('manual_refund_completed_by')->nullable()->after('manual_refund_completed_at')
                    ->constrained('users')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('payments', 'manual_refund_reference')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('manual_refund_reference')->nullable()->after('manual_refund_completed_by');
            });
        }

        if (! Schema::hasColumn('payments', 'manual_refund_note')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('manual_refund_note', 500)->nullable()->after('manual_refund_reference');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payments', 'manual_refund_completed_by')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropForeign(['manual_refund_completed_by']);
                $table->dropColumn('manual_refund_completed_by');
            });
        }

        foreach (['manual_refund_note', 'manual_refund_reference', 'manual_refund_completed_at'] as $column) {
            if (Schema::hasColumn('payments', $column)) {
                Schema::table('payments', function (Blueprint $table) use ($column) {
                    if ($column === 'manual_refund_completed_at') {
                        $table->dropIndex(['manual_refund_completed_at']);
                    }
                    $table->dropColumn($column);
                });
            }
        }
    }
};

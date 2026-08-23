<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('gateway_transaction_id')->nullable()->change();

            if (! Schema::hasColumn('payments', 'paid_amount')) {
                $table->decimal('paid_amount', 12, 2)->default(0)->after('amount');
            }
            if (! Schema::hasColumn('payments', 'paid_at')) {
                $table->timestamp('paid_at')->nullable()->after('paid_amount')->index();
            }
            if (! Schema::hasColumn('payments', 'refunded_at')) {
                $table->timestamp('refunded_at')->nullable()->after('paid_at')->index();
            }
            if (! Schema::hasColumn('payments', 'confirmed_by')) {
                $table->foreignId('confirmed_by')->nullable()->after('paid_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('payments', 'terminal_reason')) {
                $table->string('terminal_reason')->nullable()->after('status');
            }
        });

        DB::table('payments')->where('status', 'success')->update([
            'status' => 'paid',
            'paid_amount' => DB::raw('amount'),
            'paid_at' => DB::raw('COALESCE(paid_at, updated_at)'),
        ]);
    }

    public function down(): void
    {
        DB::table('payments')->where('status', 'paid')->update(['status' => 'success']);

        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'confirmed_by')) {
                $table->dropForeign(['confirmed_by']);
            }
            foreach (['paid_amount', 'paid_at', 'refunded_at', 'confirmed_by', 'terminal_reason'] as $column) {
                if (Schema::hasColumn('payments', $column)) {
                    $table->dropColumn($column);
                }
            }
            $table->string('gateway_transaction_id')->nullable(false)->change();
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UNIQUE_INDEX = 'orders_user_id_idempotency_key_unique';

    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'idempotency_key')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('idempotency_key', 128)->nullable()->after('user_id');
            });
        }

        if (! Schema::hasColumn('orders', 'idempotency_fingerprint')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->char('idempotency_fingerprint', 64)->nullable()->after('idempotency_key');
            });
        }

        if (! Schema::hasIndex('orders', self::UNIQUE_INDEX)) {
            Schema::table('orders', function (Blueprint $table) {
                // PostgreSQL permits multiple NULL values, so clients that omit the
                // optional key keep the pre-existing behavior. A supplied key is
                // unique only within its authenticated user.
                $table->unique(['user_id', 'idempotency_key'], self::UNIQUE_INDEX);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('orders', self::UNIQUE_INDEX)) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropUnique(self::UNIQUE_INDEX);
            });
        }

        $columns = array_values(array_filter(
            ['idempotency_key', 'idempotency_fingerprint'],
            fn (string $column): bool => Schema::hasColumn('orders', $column),
        ));

        if ($columns !== []) {
            Schema::table('orders', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};

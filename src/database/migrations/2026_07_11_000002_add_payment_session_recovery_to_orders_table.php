<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'payment_url')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->text('payment_url')->nullable();
            });
        }

        if (! Schema::hasColumn('orders', 'payment_session_expires_at')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->timestampTz('payment_session_expires_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        $columns = array_values(array_filter(
            ['payment_url', 'payment_session_expires_at'],
            fn (string $column): bool => Schema::hasColumn('orders', $column),
        ));

        if ($columns !== []) {
            Schema::table('orders', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};

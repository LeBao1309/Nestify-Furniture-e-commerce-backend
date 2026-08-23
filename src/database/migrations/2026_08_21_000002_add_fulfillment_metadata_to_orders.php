<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('carrier_name')->nullable()->after('notes');
            $table->string('tracking_number')->nullable()->after('carrier_name');
            $table->timestamp('shipped_at')->nullable()->after('tracking_number');
            $table->timestamp('delivered_at')->nullable()->after('shipped_at');
            $table->timestamp('delivery_failed_at')->nullable()->after('delivered_at');
            $table->timestamp('returned_to_store_at')->nullable()->after('delivery_failed_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'carrier_name', 'tracking_number', 'shipped_at', 'delivered_at',
                'delivery_failed_at', 'returned_to_store_at',
            ]);
        });
    }
};

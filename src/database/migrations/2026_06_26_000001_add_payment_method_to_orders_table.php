<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // How the order is paid: 'payos' = online via PayOS, 'cod' = cash on delivery.
            // COD orders skip the pending_payment/paid cycle and are confirmed at placement.
            $table->string('payment_method')->default('payos')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('payment_method');
        });
    }
};

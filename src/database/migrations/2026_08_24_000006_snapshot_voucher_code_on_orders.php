<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('voucher_code')->nullable()->after('voucher_id');
        });

        // Only backfill codes still supported by persisted voucher evidence.
        // A deleted legacy voucher stays unknown instead of fabricating history.
        DB::table('orders')
            ->whereNotNull('voucher_id')
            ->whereNull('voucher_code')
            ->orderBy('id')
            ->chunkById(500, function ($orders): void {
                $codes = DB::table('vouchers')
                    ->whereIn('id', $orders->pluck('voucher_id')->filter()->unique())
                    ->pluck('code', 'id');

                foreach ($orders as $order) {
                    if ($codes->has($order->voucher_id)) {
                        DB::table('orders')->where('id', $order->id)->update([
                            'voucher_code' => $codes->get($order->voucher_id),
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('voucher_code'));
    }
};

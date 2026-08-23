<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('orders')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('payments')
                ->whereColumn('payments.order_id', 'orders.id'))
            ->orderBy('orders.id')
            ->select(['orders.id', 'orders.total', 'orders.payment_method', 'orders.status', 'orders.created_at', 'orders.updated_at'])
            ->chunkById(500, function ($orders): void {
                $rows = $orders->map(function ($order): array {
                    $waived = (float) $order->total === 0.0;
                    $isLegacyCod = $order->payment_method === 'cod';

                    return [
                        'order_id' => $order->id,
                        'gateway' => $waived ? 'waived' : $order->payment_method,
                        'gateway_transaction_id' => null,
                        'status' => $waived ? 'waived' : 'pending',
                        'terminal_reason' => $isLegacyCod ? 'legacy_cod_requires_verification' : null,
                        'amount' => $order->total,
                        'paid_amount' => 0,
                        'raw_response' => json_encode([
                            'backfill' => true,
                            'legacy_order_status' => $order->status,
                        ], JSON_THROW_ON_ERROR),
                        'created_at' => $order->created_at,
                        'updated_at' => $order->updated_at,
                    ];
                })->all();

                DB::table('payments')->insertOrIgnore($rows);
            }, 'orders.id', 'id');
    }

    public function down(): void
    {
        DB::table('payments')
            ->where('raw_response->backfill', true)
            ->whereNull('gateway_transaction_id')
            ->delete();
    }
};

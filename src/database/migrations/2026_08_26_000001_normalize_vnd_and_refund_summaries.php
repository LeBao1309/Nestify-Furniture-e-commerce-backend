<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->normalize('product_variants', ['price', 'sale_price']);
        $this->normalize('vouchers', ['max_discount', 'min_order_value']);
        DB::table('vouchers')->where('type', 'fixed')->orderBy('id')->eachById(function ($voucher): void {
            $rounded = round((float) $voucher->value, 0, PHP_ROUND_HALF_UP);
            if ((float) $voucher->value !== $rounded) {
                DB::table('vouchers')->where('id', $voucher->id)->update(['value' => $rounded]);
                $this->audit('vouchers', $voucher->id, ['value' => $voucher->value], ['value' => $rounded]);
            }
        });
        $this->normalize('cart_items', ['unit_price_snapshot']);
        $this->normalize('order_items', ['unit_price']);
        $this->normalize('payments', ['amount', 'paid_amount', 'refunded_amount']);
        $this->normalize('refunds', ['amount']);
        $this->normalize('payment_events', ['amount']);

        DB::table('orders')->orderBy('id')->eachById(function ($order): void {
            $subtotal = (float) DB::table('order_items')->where('order_id', $order->id)
                ->selectRaw('COALESCE(SUM(unit_price * quantity), 0) AS amount')->value('amount');
            $subtotal = round($subtotal, 0, PHP_ROUND_HALF_UP);
            $total = round((float) $order->total, 0, PHP_ROUND_HALF_UP);
            if ($subtotal < $total) {
                $this->audit('order', $order->id, ['normalization_blocked' => true], ['reason' => 'total_exceeds_rounded_items']);
                return;
            }
            $new = ['subtotal' => $subtotal, 'discount_amount' => $subtotal - $total, 'total' => $total];
            $old = ['subtotal' => $order->subtotal, 'discount_amount' => $order->discount_amount, 'total' => $order->total];
            if ($this->changed($old, $new)) {
                DB::table('orders')->where('id', $order->id)->update($new);
                $this->audit('order', $order->id, $old, $new);
            }
        });

        DB::table('payments')->orderBy('id')->eachById(function ($payment): void {
            $succeeded = (float) DB::table('refunds')->where('payment_id', $payment->id)->where('status', 'succeeded')->sum('amount');
            $status = $succeeded <= 0 ? ($payment->paid_amount > 0 ? 'paid' : $payment->status)
                : ($succeeded >= (float) $payment->paid_amount ? 'refunded' : 'partially_refunded');
            DB::table('payments')->where('id', $payment->id)->update([
                'refunded_amount' => $succeeded,
                'status' => $status,
                'refunded_at' => $succeeded > 0 ? ($payment->refunded_at ?? now()) : null,
            ]);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'product_variants' => ['price', 'sale_price'], 'vouchers' => ['max_discount', 'min_order_value'],
                'cart_items' => ['unit_price_snapshot'], 'order_items' => ['unit_price'],
                'orders' => ['subtotal', 'discount_amount', 'total'], 'payments' => ['amount', 'paid_amount', 'refunded_amount'],
                'refunds' => ['amount'], 'payment_events' => ['amount'],
            ] as $table => $columns) {
                foreach ($columns as $column) {
                    DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_vnd_integer CHECK ({$column} IS NULL OR {$column} = ROUND({$column}))");
                }
            }
            DB::statement("ALTER TABLE vouchers ADD CONSTRAINT vouchers_fixed_value_vnd_integer CHECK (type <> 'fixed' OR value = ROUND(value))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') return;
        DB::statement('ALTER TABLE vouchers DROP CONSTRAINT IF EXISTS vouchers_fixed_value_vnd_integer');
        foreach (['product_variants'=>['price','sale_price'],'vouchers'=>['max_discount','min_order_value'],'cart_items'=>['unit_price_snapshot'],'order_items'=>['unit_price'],'orders'=>['subtotal','discount_amount','total'],'payments'=>['amount','paid_amount','refunded_amount'],'refunds'=>['amount'],'payment_events'=>['amount']] as $table => $columns) {
            foreach ($columns as $column) DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_{$column}_vnd_integer");
        }
    }

    private function normalize(string $table, array $columns): void
    {
        DB::table($table)->orderBy('id')->eachById(function ($row) use ($table, $columns): void {
            $old = []; $new = [];
            foreach ($columns as $column) {
                if ($row->{$column} === null) continue;
                $rounded = round((float) $row->{$column}, 0, PHP_ROUND_HALF_UP);
                if ((float) $row->{$column} !== $rounded) { $old[$column] = $row->{$column}; $new[$column] = $rounded; }
            }
            if ($new) { DB::table($table)->where('id', $row->id)->update($new); $this->audit($table, $row->id, $old, $new); }
        });
    }

    private function changed(array $old, array $new): bool
    {
        foreach ($new as $key => $value) if ((float) $old[$key] !== (float) $value) return true;
        return false;
    }

    private function audit(string $type, int $id, array $old, array $new): void
    {
        DB::table('audit_logs')->insert(['user_id'=>null,'action'=>'money.vnd_normalized','entity_type'=>$type,'entity_id'=>$id,'old_values'=>json_encode($old),'new_values'=>json_encode($new),'created_at'=>now(),'updated_at'=>now()]);
    }
};

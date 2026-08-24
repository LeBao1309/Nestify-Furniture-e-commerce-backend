<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileLegacyRefunds extends Command
{
    protected $signature = 'commerce:reconcile-refunds';
    protected $description = 'Idempotently import legacy cumulative payment refunds without fabricating transfer success';

    public function handle(): int
    {
        $created = 0;
        $unknown = 0;
        DB::table('payments')->where('refunded_amount', '>', 0)->orderBy('id')->chunkById(200, function ($payments) use (&$created, &$unknown): void {
            foreach ($payments as $payment) {
                $proved = $payment->manual_refund_completed_at !== null && $payment->manual_refund_reference !== null;
                $status = $proved ? 'succeeded' : 'legacy_unknown';
                $at = $payment->refunded_at ?? $payment->updated_at ?? now();
                $inserted = DB::table('refunds')->insertOrIgnore([
                    'order_id' => $payment->order_id, 'payment_id' => $payment->id,
                    'amount' => $payment->refunded_amount, 'currency' => 'VND', 'status' => $status,
                    'reason' => 'Imported from legacy cumulative payment refund state',
                    'idempotency_key' => "legacy:payment:{$payment->id}:cumulative",
                    'request_fingerprint' => hash('sha256', implode('|', [$payment->id, $payment->refunded_amount, $status])),
                    'external_reference' => $proved ? $payment->manual_refund_reference : null,
                    'requested_by' => null, 'completed_by' => $proved ? $payment->manual_refund_completed_by : null,
                    'requested_at' => $at, 'completed_at' => $proved ? $payment->manual_refund_completed_at : null,
                    'created_at' => $at, 'updated_at' => $payment->updated_at ?? $at,
                ]);
                $created += $inserted;
                if (! $proved) $unknown++;
            }
        });
        $this->info("Created {$created} legacy refund row(s); {$unknown} payment(s) remain evidence-unknown.");
        return self::SUCCESS;
    }
}

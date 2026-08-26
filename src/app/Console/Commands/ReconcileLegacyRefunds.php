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

        // ── Pass 2: cancelled PayOS orders with payment.status=paid but refunded_amount=0 ──
        // These are pre-refund-system records: the order was cancelled but the payment was
        // never terminated. Since refunded_amount=0 means no money was ever tracked as
        // returned to the customer, we mark the payment as failed/terminal rather than
        // inventing a refund obligation — the money trail is simply absent from the legacy data.
        // Skip any that already have an open Refund row or a PaymentException (already tracked).
        $terminated = 0;
        $stalePayments = DB::table('payments as p')
            ->join('orders as o', 'o.id', '=', 'p.order_id')
            ->where('o.status', 'cancelled')
            ->where('p.status', 'paid')
            ->where('p.refunded_amount', '<=', 0)
            ->whereNotExists(fn ($q) => $q->from('refunds as r')
                ->whereColumn('r.payment_id', 'p.id')
                ->whereIn('r.status', ['requested', 'processing', 'needs_review', 'legacy_unknown', 'succeeded']))
            ->whereNotExists(fn ($q) => $q->from('payment_exceptions as pe')
                ->whereColumn('pe.order_id', 'o.id')
                ->whereIn('pe.status', ['open', 'refund_pending']))
            ->select('p.id', 'p.updated_at')
            ->orderBy('p.id')
            ->get();

        foreach ($stalePayments as $payment) {
            DB::table('payments')->where('id', $payment->id)->update([
                'status' => 'failed',
                'terminal_reason' => 'order_cancelled',
                'updated_at' => now(),
            ]);
            $terminated++;
        }

        if ($terminated > 0) {
            $this->info("Terminated {$terminated} stale paid payment(s) for legacy cancelled orders (no refund evidence; marked failed).");
        }

        return self::SUCCESS;
    }
}

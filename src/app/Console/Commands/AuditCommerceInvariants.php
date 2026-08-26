<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\PaymentException;
use App\Models\ProductVariant;
use App\Models\Refund;
use Illuminate\Console\Command;

class AuditCommerceInvariants extends Command
{
    protected $signature = 'commerce:audit-invariants {--json : Emit machine-readable output}';
    protected $description = 'Detect sales invariants that require operator investigation; never auto-corrects data';

    public function handle(): int
    {
        $findings = [
            'invalid_variant_reservations' => ProductVariant::query()
                ->whereColumn('reserved_quantity', '>', 'stock_quantity')->orWhere('reserved_quantity', '<', 0)->pluck('id')->all(),
            // A cancelled order whose payment is still "paid" is anomalous UNLESS:
            // (a) there is an open PaymentException (already excluded below), OR
            // (b) a refund obligation row exists in an open / consuming-capacity status
            //     (requested, processing, needs_review, legacy_unknown) — this is the
            //     expected state when an admin cancels a paid PayOS order: the payment
            //     stays "paid" until the manual payout is completed (Refund → succeeded).
            'cancelled_with_verified_paid_payment' => Order::query()->where('status', 'cancelled')
                ->whereHas('latestPayment', fn ($query) => $query->where('status', 'paid'))
                ->whereDoesntHave('paymentExceptions', fn ($query) => $query->whereIn('status', ['open', 'refund_pending']))
                ->whereDoesntHave('refunds', fn ($query) => $query->whereIn('status', ['requested', 'processing', 'needs_review', 'legacy_unknown']))
                ->pluck('id')->all(),
            'succeeded_refunds_without_reference' => Refund::query()->where('status', 'succeeded')
                ->where(fn ($query) => $query->whereNull('external_reference')->orWhereNull('completed_at')->orWhereNull('completed_by'))->pluck('id')->all(),
            'open_payment_exceptions' => PaymentException::query()->whereIn('status', ['open', 'refund_pending'])->pluck('id')->all(),
        ];

        if ($this->option('json')) {
            $this->line(json_encode($findings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        } else {
            foreach ($findings as $name => $ids) $this->line($name.': '.($ids === [] ? 'none' : implode(', ', $ids)));
        }

        return collect($findings)->except('open_payment_exceptions')->flatten()->isEmpty() ? self::SUCCESS : self::FAILURE;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ReconcileStalePaymentsCommand extends Command
{
    protected $signature = 'payments:reconcile-stale {--limit=50 : Maximum orders checked per run}';

    protected $description = 'Reconcile stale and legacy pending PayOS orders, including locally cancelled orders';

    private const STALE_AFTER_MINUTES = 10;

    private const EXPIRES_AFTER_MINUTES = 30;

    public function handle(PaymentService $paymentService): int
    {
        $limit = max(1, min((int) $this->option('limit'), 200));
        $now = now();

        $orders = Order::query()
            ->where(function ($query) {
                $query->where('status', OrderStatus::PendingPayment->value)
                    ->orWhere(function ($query) {
                        $query->where('status', OrderStatus::PendingConfirmation->value)
                            ->where('payment_method', 'payos')
                            ->whereHas('latestPayment', fn ($payment) => $payment->where('status', 'pending'));
                    })->orWhere(function ($query) {
                        // Expiry may win before PayOS success is discovered. Continue
                        // reconciling the terminal order until PayOS gives a definitive
                        // result; recordTransaction keeps fulfilment cancelled.
                        $query->where('status', OrderStatus::Cancelled->value)
                            ->where('payment_method', 'payos')
                            ->whereHas('latestPayment', fn ($payment) => $payment
                                ->whereNull('reconciled_at')
                                ->where(function ($payment) {
                                    $payment->where('status', 'pending')
                                        ->orWhere('terminal_reason', 'reservation_expired');
                                }))
                            ->whereDoesntHave('paymentEvents', fn ($event) => $event->where('event_type', 'payment_succeeded'));
                    });
            })
            ->where('created_at', '<=', $now->copy()->subMinutes(self::STALE_AFTER_MINUTES))
            ->oldest('created_at')
            ->limit($limit)
            ->get();

        $failures = 0;

        foreach ($orders as $order) {
            try {
                $result = $paymentService->reconcile($order);
                $status = $result['payment_status'];

                Log::info('[Payment] stale reconciliation completed', [
                    'order_id' => $order->id,
                    'payment_status' => $status,
                    'order_status' => $result['order']->status->value,
                ]);

                $this->line("Order {$order->id}: {$status}");
            } catch (Throwable $exception) {
                $failures++;

                Log::error('[Payment] stale reconciliation failed', [
                    'order_id' => $order->id,
                    'exception' => $exception->getMessage(),
                ]);

                report($exception);
                $this->error("Order {$order->id}: {$exception->getMessage()}");
            }
        }

        $this->info(sprintf(
            'Checked %d stale payment(s); %d failure(s).',
            $orders->count(),
            $failures,
        ));

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}

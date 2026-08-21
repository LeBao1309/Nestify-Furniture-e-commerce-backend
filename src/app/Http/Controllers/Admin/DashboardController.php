<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

final class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $interval = $request->string('interval', 'day')->toString();
        abort_unless(in_array($interval, ['day', 'week', 'month'], true), 422, 'Khoảng gom nhóm không hợp lệ.');
        $timezone = 'Asia/Ho_Chi_Minh';
        $to = $request->filled('date_to')
            ? Carbon::parse($request->string('date_to')->toString(), $timezone)->endOfDay()
            : now($timezone)->endOfDay();
        $from = $request->filled('date_from')
            ? Carbon::parse($request->string('date_from')->toString(), $timezone)->startOfDay()
            : $to->copy()->startOfMonth();
        abort_if($from->gt($to), 422, 'Khoảng thời gian báo cáo không hợp lệ.');

        $ordersByStatus = Order::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $manualRefundQuery = Payment::query()
            ->where('gateway', 'payos')
            ->where('status', PaymentStatus::Refunded)
            ->whereNull('manual_refund_completed_at')
            ->whereHas('order.cancellationAudit', fn ($query) => $query->where('new_values->refund_recorded', true));

        $recentManualRefunds = (clone $manualRefundQuery)
            ->with(['order:id,order_number,user_id', 'order.cancellationAudit'])
            ->latest('payments.updated_at')
            ->limit(5)
            ->get();

        $paidPayments = Payment::query()
            ->whereIn('status', [PaymentStatus::Paid, PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded])
            ->whereBetween('paid_at', [$from->copy()->utc(), $to->copy()->utc()]);
        $refundedPayments = Payment::query()
            ->whereIn('status', [PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded])
            ->whereBetween('refunded_at', [$from->copy()->utc(), $to->copy()->utc()]);
        $cashCollected = (float) (clone $paidPayments)->sum('paid_amount');
        $refunds = (float) (clone $refundedPayments)->sum('refunded_amount');
        $codReceivable = (float) Payment::query()
            ->where('gateway', 'cod')->where('status', PaymentStatus::Pending)
            ->whereHas('order', fn ($query) => $query->where('status', '!=', OrderStatus::Cancelled))
            ->sum('amount');
        $orderValue = (float) Order::query()
            ->whereBetween('created_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->where('status', '!=', OrderStatus::Cancelled)
            ->sum('total');
        $unitsSold = (int) \App\Models\OrderItem::query()
            ->whereHas('order', fn ($query) => $query
                ->where('status', OrderStatus::Delivered)
                ->whereBetween('delivered_at', [$from->copy()->utc(), $to->copy()->utc()]))
            ->sum('quantity');
        $bucketKey = static function (Carbon $date) use ($interval, $timezone): string {
            $local = $date->copy()->timezone($timezone);

            return match ($interval) {
                'week' => $local->startOfWeek()->toDateString(),
                'month' => $local->startOfMonth()->toDateString(),
                default => $local->toDateString(),
            };
        };
        $series = [];
        foreach ((clone $paidPayments)->get(['paid_amount', 'paid_at']) as $payment) {
            $key = $bucketKey($payment->paid_at);
            $series[$key] ??= ['period' => $key, 'cash_collected' => 0.0, 'refunds' => 0.0, 'net_revenue' => 0.0];
            $series[$key]['cash_collected'] += (float) $payment->paid_amount;
        }
        foreach ((clone $refundedPayments)->get(['refunded_amount', 'refunded_at']) as $payment) {
            $key = $bucketKey($payment->refunded_at);
            $series[$key] ??= ['period' => $key, 'cash_collected' => 0.0, 'refunds' => 0.0, 'net_revenue' => 0.0];
            $series[$key]['refunds'] += (float) $payment->refunded_amount;
        }
        ksort($series);
        $series = array_values(array_map(static function (array $row): array {
            $row['net_revenue'] = $row['cash_collected'] - $row['refunds'];

            return $row;
        }, $series));

        return response()->json([
            'data' => [
                'orders' => [
                    'total'           => (int) $ordersByStatus->sum(),
                    'pending_confirmation' => (int) ($ordersByStatus[OrderStatus::PendingConfirmation->value] ?? 0),
                    'pending_payment' => (int) ($ordersByStatus[OrderStatus::PendingPayment->value] ?? 0),
                    'paid'            => (int) ($ordersByStatus[OrderStatus::Paid->value] ?? 0),
                    'processing'      => (int) ($ordersByStatus[OrderStatus::Processing->value] ?? 0),
                    'shipped'         => (int) ($ordersByStatus[OrderStatus::Shipped->value] ?? 0),
                    'delivered'       => (int) ($ordersByStatus[OrderStatus::Delivered->value] ?? 0),
                    'delivery_failed' => (int) ($ordersByStatus[OrderStatus::DeliveryFailed->value] ?? 0),
                    'returned_to_store' => (int) ($ordersByStatus[OrderStatus::ReturnedToStore->value] ?? 0),
                    'cancelled'       => (int) ($ordersByStatus[OrderStatus::Cancelled->value] ?? 0),
                ],
                'revenue' => $cashCollected - $refunds,
                'finance' => [
                    'date_from' => $from->toDateString(),
                    'date_to' => $to->toDateString(),
                    'timezone' => $timezone,
                    'interval' => $interval,
                    'order_value' => $orderValue,
                    'cash_collected' => $cashCollected,
                    'refunds' => $refunds,
                    'net_revenue' => $cashCollected - $refunds,
                    'cod_receivable' => $codReceivable,
                    'units_sold' => $unitsSold,
                    'series' => $series,
                ],
                'operations' => [
                    'pending_confirmation' => (int) ($ordersByStatus[OrderStatus::PendingConfirmation->value] ?? 0),
                    'processing' => (int) ($ordersByStatus[OrderStatus::Processing->value] ?? 0),
                    'shipped' => (int) ($ordersByStatus[OrderStatus::Shipped->value] ?? 0),
                    'delivery_failed' => (int) ($ordersByStatus[OrderStatus::DeliveryFailed->value] ?? 0),
                    'cod_receivable_count' => Payment::query()->where('gateway', 'cod')->where('status', PaymentStatus::Pending)->count(),
                    'low_stock' => \App\Models\ProductVariant::query()->whereRaw('(stock_quantity - reserved_quantity) <= 5')->count(),
                ],
                'catalog' => [
                    'products'        => (int) Product::count(),
                    'active_products' => (int) Product::where('status', ProductStatus::Active)->count(),
                ],
                'customers'       => (int) User::count(),
                'pending_reviews' => (int) Review::where('status', ReviewStatus::Pending)->count(),
                'manual_refunds'  => [
                    'count'        => (clone $manualRefundQuery)->count(),
                    'total_amount' => (float) (clone $manualRefundQuery)->sum('refunded_amount'),
                    'orders'       => $recentManualRefunds->map(fn (Payment $payment) => [
                        'id'           => $payment->order->id,
                        'order_number' => $payment->order->order_number,
                        'amount'       => (float) $payment->refunded_amount,
                        'reason'       => $payment->order->cancellationAudit?->new_values['reason'] ?? null,
                        'cancelled_at' => $payment->order->cancellationAudit?->created_at?->toIso8601String(),
                    ])->values(),
                ],
            ],
        ]);
    }
}

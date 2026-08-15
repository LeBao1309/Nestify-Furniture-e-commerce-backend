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

final class DashboardController extends Controller
{
    /** Order statuses that represent realised revenue (money received, not refunded/cancelled). */
    private const REVENUE_STATUSES = [
        OrderStatus::Paid,
        OrderStatus::Processing,
        OrderStatus::Shipped,
        OrderStatus::Delivered,
    ];

    public function index(): JsonResponse
    {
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

        return response()->json([
            'data' => [
                'orders' => [
                    'total'           => (int) $ordersByStatus->sum(),
                    'pending_payment' => (int) ($ordersByStatus[OrderStatus::PendingPayment->value] ?? 0),
                    'paid'            => (int) ($ordersByStatus[OrderStatus::Paid->value] ?? 0),
                    'processing'      => (int) ($ordersByStatus[OrderStatus::Processing->value] ?? 0),
                    'shipped'         => (int) ($ordersByStatus[OrderStatus::Shipped->value] ?? 0),
                    'delivered'       => (int) ($ordersByStatus[OrderStatus::Delivered->value] ?? 0),
                    'cancelled'       => (int) ($ordersByStatus[OrderStatus::Cancelled->value] ?? 0),
                ],
                'revenue' => (float) Order::whereIn('status', self::REVENUE_STATUSES)->sum('total'),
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

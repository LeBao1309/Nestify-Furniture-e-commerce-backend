<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Enums\ReviewStatus;
use App\Enums\RefundStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PaymentException;
use App\Models\Refund;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'interval' => ['nullable', 'in:day,week,month'],
        ]);
        $interval = $filters['interval'] ?? 'day';
        $timezone = 'Asia/Ho_Chi_Minh';
        $to = isset($filters['date_to'])
            ? Carbon::parse($filters['date_to'], $timezone)->endOfDay()
            : now($timezone)->endOfDay();
        $from = isset($filters['date_from'])
            ? Carbon::parse($filters['date_from'], $timezone)->startOfDay()
            : $to->copy()->startOfMonth();
        if ($from->diffInDays($to) > 366) {
            throw ValidationException::withMessages([
                'date_from' => 'Khoảng báo cáo tối đa là 366 ngày.',
            ]);
        }

        $ordersByStatus = Order::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $openRefundStatuses = array_map(fn (RefundStatus $status) => $status->value, RefundStatus::openObligation());
        $manualRefundQuery = Refund::query()->whereIn('status', $openRefundStatuses);

        $recentManualRefunds = (clone $manualRefundQuery)
            ->with(['order:id,order_number,user_id'])
            ->latest('requested_at')
            ->limit(5)
            ->get();

        $paidPayments = Payment::query()
            ->whereIn('status', [PaymentStatus::Paid, PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded])
            ->whereBetween('paid_at', [$from->copy()->utc(), $to->copy()->utc()]);
        $cashCollected = (float) (clone $paidPayments)->sum('paid_amount');
        $transferredRefunds = Refund::query()->where('status', 'succeeded')
            ->whereBetween('completed_at', [$from->copy()->utc(), $to->copy()->utc()]);
        $pendingRefunds = Refund::query()->whereIn('status', $openRefundStatuses)
            ->whereBetween('requested_at', [$from->copy()->utc(), $to->copy()->utc()]);
        $refundTransferred = (float) (clone $transferredRefunds)->sum('amount');
        $refundPending = (float) (clone $pendingRefunds)->sum('amount');
        $currentRefundObligation = (float) (clone $manualRefundQuery)->sum('amount');
        $codReceivable = (float) Payment::query()
            ->where('gateway', 'cod')->where('status', PaymentStatus::Pending)
            ->whereHas('order', fn ($query) => $query->where('status', '!=', OrderStatus::Cancelled))
            ->sum('amount');
        $orderValue = (float) Order::query()
            ->whereBetween('created_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->where('status', '!=', OrderStatus::Cancelled)
            ->sum('total');
        $unitsSold = (int) OrderItem::query()
            ->whereHas('order', fn ($query) => $query
                ->where('status', OrderStatus::Delivered)
                ->whereBetween('delivered_at', [$from->copy()->utc(), $to->copy()->utc()]))
            ->sum('quantity');
        $periodOrderCounts = Order::query()
            ->whereBetween('created_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $bucketKey = static function (Carbon $date) use ($interval, $timezone): string {
            $local = $date->copy()->timezone($timezone);

            return match ($interval) {
                'week' => $local->startOfWeek()->toDateString(),
                'month' => $local->startOfMonth()->toDateString(),
                default => $local->toDateString(),
            };
        };
        $series = [];
        foreach ((clone $paidPayments)->cursor() as $payment) {
            $key = $bucketKey($payment->paid_at);
            $series[$key] ??= ['period' => $key, 'cash_collected' => 0.0, 'refunds' => 0.0, 'net_collected_cash' => 0.0];
            $series[$key]['cash_collected'] += (float) $payment->paid_amount;
        }
        foreach ((clone $transferredRefunds)->cursor() as $refund) {
            $key = $bucketKey($refund->completed_at);
            $series[$key] ??= ['period' => $key, 'cash_collected' => 0.0, 'refunds' => 0.0, 'net_collected_cash' => 0.0];
            $series[$key]['refunds'] += (float) $refund->amount;
        }
        ksort($series);
        $series = array_values(array_map(static function (array $row): array {
            $row['net_collected_cash'] = $row['cash_collected'] - $row['refunds'];
            $row['net_revenue'] = $row['net_collected_cash']; // Deprecated compatibility alias.

            return $row;
        }, $series));

        $inventoryTotals = ProductVariant::query()
            ->selectRaw('COALESCE(SUM(stock_quantity), 0) as on_hand')
            ->selectRaw('COALESCE(SUM(reserved_quantity), 0) as reserved')
            ->selectRaw('COALESCE(SUM(stock_quantity - reserved_quantity), 0) as available')
            ->first();
        $movementSeries = [];
        $movementTotals = ['stock_in' => 0, 'stock_out' => 0, 'reserved_in' => 0, 'reserved_out' => 0];
        $movements = StockMovement::query()
            ->whereBetween('created_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->cursor();
        foreach ($movements as $movement) {
            $key = $bucketKey($movement->created_at);
            $movementSeries[$key] ??= [
                'period' => $key,
                'stock_in' => 0,
                'stock_out' => 0,
                'reserved_in' => 0,
                'reserved_out' => 0,
            ];
            $stockDelta = $movement->stock_after - $movement->stock_before;
            $reservedDelta = $movement->reserved_after - $movement->reserved_before;
            $stockKey = $stockDelta >= 0 ? 'stock_in' : 'stock_out';
            $reservedKey = $reservedDelta >= 0 ? 'reserved_in' : 'reserved_out';
            $movementSeries[$key][$stockKey] += abs($stockDelta);
            $movementSeries[$key][$reservedKey] += abs($reservedDelta);
            $movementTotals[$stockKey] += abs($stockDelta);
            $movementTotals[$reservedKey] += abs($reservedDelta);
        }
        ksort($movementSeries);

        $productSales = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('orders.status', OrderStatus::Delivered->value)
            ->whereBetween('orders.delivered_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->groupBy('products.id', 'products.name', 'products.slug')
            ->select(
                'products.id',
                'products.name',
                'products.slug',
                DB::raw('SUM(order_items.quantity) as units_sold'),
                DB::raw('SUM(order_items.quantity * order_items.unit_price) as delivered_value'),
            )
            ->orderByDesc('units_sold')
            ->orderBy('products.id')
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'slug' => $row->slug,
                'units_sold' => (int) $row->units_sold,
                'delivered_value' => (float) $row->delivered_value,
            ]);
        $topSellers = $productSales->take(10)->values();

        $activeProducts = Product::query()->where('status', ProductStatus::Active)
            ->orderBy('name')->get(['id', 'name', 'slug']);
        $salesByProduct = $productSales->keyBy('id');
        $bottomSellers = $activeProducts->map(function (Product $product) use ($salesByProduct): array {
            $sale = $salesByProduct->get($product->id);

            return [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'units_sold' => (int) ($sale['units_sold'] ?? 0),
                'delivered_value' => (float) ($sale['delivered_value'] ?? 0),
            ];
        })->sortBy([['units_sold', 'asc'], ['name', 'asc']])->take(5)->values();

        $inventoryLeaders = DB::table('products')
            ->join('product_variants', 'product_variants.product_id', '=', 'products.id')
            ->where('products.status', ProductStatus::Active->value)
            ->groupBy('products.id', 'products.name', 'products.slug')
            ->select(
                'products.id', 'products.name', 'products.slug',
                DB::raw('SUM(product_variants.stock_quantity) as on_hand'),
                DB::raw('SUM(product_variants.reserved_quantity) as reserved'),
                DB::raw('SUM(product_variants.stock_quantity - product_variants.reserved_quantity) as available'),
            )
            ->orderByDesc('on_hand')->orderBy('products.id')->limit(5)->get()
            ->map(function ($row) use ($salesByProduct): array {
                $sale = $salesByProduct->get((int) $row->id);

                return [
                    'id' => (int) $row->id, 'name' => $row->name, 'slug' => $row->slug,
                    'on_hand' => (int) $row->on_hand, 'reserved' => (int) $row->reserved,
                    'available' => (int) $row->available,
                    'units_sold' => (int) ($sale['units_sold'] ?? 0),
                ];
            });

        $weeklyPresence = [];
        $weeklySales = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
            ->where('orders.status', OrderStatus::Delivered->value)
            ->whereBetween('orders.delivered_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->select('product_variants.product_id', 'orders.delivered_at', 'order_items.quantity')
            ->cursor();
        foreach ($weeklySales as $sale) {
            $productId = (int) $sale->product_id;
            $week = Carbon::parse($sale->delivered_at)->timezone($timezone)->startOfWeek()->toDateString();
            $weeklyPresence[$productId][$week] = ($weeklyPresence[$productId][$week] ?? 0) + (int) $sale->quantity;
        }
        $steadySellers = $productSales->map(function (array $sale) use ($weeklyPresence): array {
            $sale['active_weeks'] = count($weeklyPresence[$sale['id']] ?? []);

            return $sale;
        })->sortBy([['active_weeks', 'desc'], ['units_sold', 'desc']])->take(5)->values();

        $paymentMix = (clone $paidPayments)
            ->selectRaw('gateway, COALESCE(SUM(paid_amount), 0) as amount, COUNT(*) as payments_count')
            ->groupBy('gateway')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->gateway => [
                'amount' => (float) $row->amount,
                'payments_count' => (int) $row->payments_count,
            ]]);
        $periodValidOrders = Order::query()
            ->whereBetween('created_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->where('status', '!=', OrderStatus::Cancelled);
        $voucherOrders = (clone $periodValidOrders)->whereNotNull('voucher_id');
        $periodCustomers = (clone $periodValidOrders)->distinct()->count('user_id');
        $newCustomers = DB::query()
            ->fromSub(
                Order::query()
                    ->where('status', '!=', OrderStatus::Cancelled)
                    ->selectRaw('user_id, MIN(created_at) as first_order_at')
                    ->groupBy('user_id'),
                'customer_first_orders'
            )
            ->whereBetween('first_order_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->count();

        $voucherUsageRows = DB::table('vouchers')
            ->leftJoin('orders', function ($join) use ($from, $to) {
                $join->on('orders.voucher_id', '=', 'vouchers.id')
                    ->where('orders.status', '!=', OrderStatus::Cancelled->value)
                    ->whereBetween('orders.created_at', [$from->copy()->utc(), $to->copy()->utc()]);
            })
            ->where('vouchers.status', 'active')
            ->groupBy('vouchers.id', 'vouchers.code')
            ->select(
                'vouchers.id', 'vouchers.code',
                DB::raw('COUNT(orders.id) as orders_count'),
                DB::raw('COALESCE(SUM(orders.discount_amount), 0) as discount_amount'),
                DB::raw('COALESCE(SUM(orders.total), 0) as order_value'),
            )
            ->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id, 'code' => $row->code,
                'orders_count' => (int) $row->orders_count,
                'discount_amount' => (float) $row->discount_amount,
                'order_value' => (float) $row->order_value,
            ]);
        $mostUsedVouchers = $voucherUsageRows->sortByDesc('orders_count')->take(5)->values();
        $leastUsedVouchers = $voucherUsageRows->sortBy([['orders_count', 'asc'], ['code', 'asc']])->take(5)->values();

        $topCustomers = DB::table('orders')
            ->join('users', 'users.id', '=', 'orders.user_id')
            ->where('orders.status', OrderStatus::Delivered->value)
            ->whereBetween('orders.delivered_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->groupBy('users.id', 'users.name')
            ->select(
                'users.id', 'users.name',
                DB::raw('COUNT(orders.id) as orders_count'),
                DB::raw('SUM(orders.total) as delivered_value'),
                DB::raw('SUM(CASE WHEN orders.voucher_id IS NOT NULL THEN 1 ELSE 0 END) as voucher_orders'),
            )
            ->orderByDesc('delivered_value')->orderBy('users.id')->limit(5)->get()
            ->map(fn ($row) => [
                'id' => (int) $row->id, 'name' => $row->name,
                'orders_count' => (int) $row->orders_count,
                'delivered_value' => (float) $row->delivered_value,
                'voucher_orders' => (int) $row->voucher_orders,
            ]);

        $flashSaleVariants = ProductVariant::query()
            ->with('product:id,name')
            ->where('flash_sale_enabled', true)
            ->orderBy('sale_ends_at')
            ->orderBy('id')
            ->get();
        $flashVariantIds = $flashSaleVariants->pluck('id');
        $flashAllocationTotals = DB::table('flash_sale_allocations')
            ->whereIn('variant_id', $flashVariantIds)
            ->groupBy('variant_id', 'status')
            ->select('variant_id', 'status', DB::raw('SUM(quantity) as units'), DB::raw('COUNT(DISTINCT order_id) as orders_count'))
            ->get()
            ->groupBy('variant_id');
        $flashDeliveredTotals = DB::table('flash_sale_allocations')
            ->join('orders', 'orders.id', '=', 'flash_sale_allocations.order_id')
            ->join('order_items', function ($join) {
                $join->on('order_items.order_id', '=', 'flash_sale_allocations.order_id')
                    ->on('order_items.variant_id', '=', 'flash_sale_allocations.variant_id');
            })
            ->whereIn('flash_sale_allocations.variant_id', $flashVariantIds)
            ->where('flash_sale_allocations.status', 'allocated')
            ->where('orders.status', OrderStatus::Delivered->value)
            ->whereBetween('orders.delivered_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->groupBy('flash_sale_allocations.variant_id')
            ->select(
                'flash_sale_allocations.variant_id',
                DB::raw('SUM(flash_sale_allocations.quantity) as delivered_units'),
                DB::raw('SUM(flash_sale_allocations.quantity * order_items.unit_price) as delivered_revenue'),
            )
            ->get()
            ->keyBy('variant_id');
        $flashRows = $flashSaleVariants->map(function (ProductVariant $variant) use ($flashAllocationTotals, $flashDeliveredTotals): array {
            $allocations = $flashAllocationTotals->get($variant->id, collect());
            $allocated = (int) ($allocations->firstWhere('status', 'allocated')->units ?? 0);
            $released = (int) ($allocations->firstWhere('status', 'released')->units ?? 0);
            $ordersAllocated = (int) ($allocations->firstWhere('status', 'allocated')->orders_count ?? 0);
            $delivered = $flashDeliveredTotals->get($variant->id);
            $status = match (true) {
                $variant->sale_starts_at?->isFuture() => 'scheduled',
                $variant->sale_ends_at?->isPast() => 'ended',
                $variant->flash_sale_remaining <= 0 => 'sold_out',
                default => 'active',
            };

            return [
                'id' => $variant->id,
                'product_id' => $variant->product_id,
                'product_name' => $variant->product->name,
                'variant_name' => $variant->name,
                'sku' => $variant->sku,
                'status' => $status,
                'quota' => (int) $variant->flash_sale_stock,
                'allocated_units' => $allocated,
                'released_units' => $released,
                'remaining_units' => $variant->flash_sale_remaining,
                'orders_allocated' => $ordersAllocated,
                'delivered_units' => (int) ($delivered->delivered_units ?? 0),
                'delivered_revenue' => (float) ($delivered->delivered_revenue ?? 0),
                'sale_starts_at' => $variant->sale_starts_at?->toIso8601String(),
                'sale_ends_at' => $variant->sale_ends_at?->toIso8601String(),
            ];
        });

        $deliveredSalesValue = (float) Order::query()->where('status', OrderStatus::Delivered)
            ->whereBetween('delivered_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->sum('total');

        return response()->json([
            'data' => [
                'orders' => [
                    'total' => (int) $ordersByStatus->sum(),
                    'pending_confirmation' => (int) ($ordersByStatus[OrderStatus::PendingConfirmation->value] ?? 0),
                    'pending_payment' => (int) ($ordersByStatus[OrderStatus::PendingPayment->value] ?? 0),
                    'paid' => (int) ($ordersByStatus[OrderStatus::Paid->value] ?? 0),
                    'processing' => (int) ($ordersByStatus[OrderStatus::Processing->value] ?? 0),
                    'shipped' => (int) ($ordersByStatus[OrderStatus::Shipped->value] ?? 0),
                    'delivered' => (int) ($ordersByStatus[OrderStatus::Delivered->value] ?? 0),
                    'delivery_failed' => (int) ($ordersByStatus[OrderStatus::DeliveryFailed->value] ?? 0),
                    'returned_to_store' => (int) ($ordersByStatus[OrderStatus::ReturnedToStore->value] ?? 0),
                    'cancelled' => (int) ($ordersByStatus[OrderStatus::Cancelled->value] ?? 0),
                ],
                'revenue' => $cashCollected - $refundTransferred, // Deprecated cash alias; remove after one compatibility cycle.
                'finance' => [
                    'date_from' => $from->toDateString(),
                    'date_to' => $to->toDateString(),
                    'timezone' => $timezone,
                    'interval' => $interval,
                    'order_value' => $orderValue,
                    'cash_collected' => $cashCollected,
                    'refunds' => $refundTransferred,
                    'refund_pending_transfer' => $refundPending,
                    'refunds_requested_in_period' => $refundPending,
                    'current_refund_obligation' => $currentRefundObligation,
                    'refund_transferred' => $refundTransferred,
                    'net_collected_cash' => $cashCollected - $refundTransferred,
                    'net_revenue' => $cashCollected - $refundTransferred, // Deprecated compatibility alias.
                    'cod_receivable' => $codReceivable,
                    'units_sold' => $unitsSold,
                    'orders_placed' => (int) $periodOrderCounts->sum(),
                    'orders_delivered' => Order::query()->where('status', OrderStatus::Delivered)
                        ->whereBetween('delivered_at', [$from->copy()->utc(), $to->copy()->utc()])->count(),
                    'delivered_sales_value' => $deliveredSalesValue,
                    'delivered_order_value' => $deliveredSalesValue, // Deprecated compatibility alias.
                    'series' => $series,
                ],
                'inventory' => [
                    'on_hand' => (int) $inventoryTotals->on_hand,
                    'reserved' => (int) $inventoryTotals->reserved,
                    'available' => (int) $inventoryTotals->available,
                    'out_of_stock' => ProductVariant::query()->whereRaw('(stock_quantity - reserved_quantity) <= 0')->count(),
                    'low_stock' => ProductVariant::query()->whereRaw('(stock_quantity - reserved_quantity) BETWEEN 1 AND 5')->count(),
                    ...$movementTotals,
                    'series' => array_values($movementSeries),
                ],
                'top_sellers' => $topSellers,
                'business_insights' => [
                    'orders' => [
                        'new' => (int) $periodOrderCounts->sum(),
                        'cancelled' => (int) ($periodOrderCounts[OrderStatus::Cancelled->value] ?? 0),
                        'refund_pending' => (clone $manualRefundQuery)->count(),
                    ],
                    'payment_mix' => $paymentMix,
                    'vouchers' => [
                        'orders_count' => (clone $voucherOrders)->count(),
                        'discount_amount' => (float) (clone $voucherOrders)->sum('discount_amount'),
                    ],
                    'customers' => [
                        'ordering' => $periodCustomers,
                        'new' => $newCustomers,
                        'returning' => max(0, $periodCustomers - $newCustomers),
                    ],
                    'bottom_sellers' => $bottomSellers,
                    'steady_sellers' => $steadySellers,
                    'inventory_leaders' => $inventoryLeaders,
                    'vouchers_most_used' => $mostUsedVouchers,
                    'vouchers_least_used' => $leastUsedVouchers,
                    'top_customers' => $topCustomers,
                ],
                'flash_sales' => [
                    'active_variants' => $flashRows->where('status', 'active')->count(),
                    'total_quota' => $flashRows->sum('quota'),
                    'allocated_units' => $flashRows->sum('allocated_units'),
                    'released_units' => $flashRows->sum('released_units'),
                    'remaining_units' => $flashRows->sum('remaining_units'),
                    'delivered_units' => $flashRows->sum('delivered_units'),
                    'delivered_revenue' => $flashRows->sum('delivered_revenue'),
                    'variants' => $flashRows->take(10)->values(),
                ],
                'operations' => [
                    'pending_confirmation' => (int) ($ordersByStatus[OrderStatus::PendingConfirmation->value] ?? 0),
                    'processing' => (int) ($ordersByStatus[OrderStatus::Processing->value] ?? 0),
                    'shipped' => (int) ($ordersByStatus[OrderStatus::Shipped->value] ?? 0),
                    'delivery_failed' => (int) ($ordersByStatus[OrderStatus::DeliveryFailed->value] ?? 0),
                    'cod_receivable_count' => Payment::query()->where('gateway', 'cod')->where('status', PaymentStatus::Pending)->count(),
                    'awaiting_online_payment' => Order::query()->where('status', OrderStatus::PendingConfirmation)
                        ->where('payment_method', 'payos')->whereHas('latestPayment', fn ($q) => $q->whereIn('status', ['pending', 'failed']))->count(),
                    'ready_for_confirmation' => Order::query()->where('status', OrderStatus::PendingConfirmation)
                        ->whereHas('latestPayment', fn ($q) => $q->where(function ($q) {
                            $q->where('status', 'waived')->orWhere(function ($q) {
                                $q->where('gateway', 'payos')->where('status', 'paid');
                            })->orWhere(function ($q) {
                                $q->where('gateway', 'cod')->where('status', 'pending');
                            });
                        }))->count(),
                    'cod_to_confirm' => Order::query()->where('status', OrderStatus::PendingConfirmation)
                        ->where('payment_method', 'cod')->whereHas('latestPayment', fn ($q) => $q->where('status', 'pending'))->count(),
                    'cod_collection_due' => Order::query()->whereIn('status', [OrderStatus::Shipped, OrderStatus::Delivered])
                        ->where('payment_method', 'cod')->whereHas('latestPayment', fn ($q) => $q->where('status', 'pending'))->count(),
                    'refunds_needs_review' => Refund::query()->whereIn('status', ['needs_review', 'legacy_unknown'])->count(),
                    'low_stock' => ProductVariant::query()->whereRaw('(stock_quantity - reserved_quantity) <= 5')->count(),
                    'return_requests_pending' => ReturnRequest::query()->where('status', 'requested')->count(),
                    'return_refunds_pending' => ReturnRequest::query()->where('status', 'received')->count(),
                    'return_payouts_pending' => ReturnRequest::query()->where('status', 'refund_pending')->count(),
                    'payment_exceptions' => PaymentException::query()->whereIn('status', ['open', 'refund_pending'])->count(),
                ],
                'catalog' => [
                    'products' => (int) Product::count(),
                    'active_products' => (int) Product::where('status', ProductStatus::Active)->count(),
                ],
                'customers' => (int) User::count(),
                'pending_reviews' => (int) Review::where('status', ReviewStatus::Pending)->count(),
                'manual_refunds' => [
                    'count' => (clone $manualRefundQuery)->count(),
                    'total_amount' => (float) (clone $manualRefundQuery)->sum('amount'),
                    'orders' => $recentManualRefunds->map(fn (Refund $refund) => [
                        'id' => $refund->order->id,
                        'order_number' => $refund->order->order_number,
                        'refund_id' => $refund->id,
                        'amount' => (float) $refund->amount,
                        'reason' => $refund->reason,
                        'cancelled_at' => $refund->requested_at?->toIso8601String(),
                    ])->values(),
                ],
            ],
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\ApplyVoucher;
use App\Actions\CommitInventory;
use App\Actions\ConsumeVoucher;
use App\Actions\ReleaseInventory;
use App\Actions\ReleaseVoucher;
use App\Actions\ReserveInventory;
use App\Actions\RestockInventory;
use App\Actions\SnapshotOrderData;
use App\DTOs\OrderCreateDTO;
use App\Enums\OrderStatus;
use App\Events\OrderCancelledByCustomer;
use App\Exceptions\DuplicateIdempotencyKeyException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidOrderTransitionException;
use App\Exceptions\StaffCannotPurchaseException;
use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly ReserveInventory $reserveInventory,
        private readonly ApplyVoucher $applyVoucher,
        private readonly ConsumeVoucher $consumeVoucher,
        private readonly ReleaseVoucher $releaseVoucher,
        private readonly SnapshotOrderData $snapshotOrder,
        private readonly ReleaseInventory $releaseInventory,
        private readonly RestockInventory $restockInventory,
        private readonly CommitInventory $commitInventory,
        private readonly PaymentService $paymentService,
    ) {}

    /**
     * Create an order from the user's cart.
     *
     * Flow: validate cart → validate address ownership → reserve inventory →
     *       apply voucher (optional) → create order → snapshot → clear cart → dispatch event.
     *
     * @throws InsufficientStockException
     * @throws DuplicateIdempotencyKeyException
     * @throws VoucherExhaustedException
     * @throws VoucherNotApplicableException
     */
    public function create(OrderCreateDTO $dto, User $user): Order
    {
        Log::info('[Order] create', ['user_id' => $user->id, 'source' => $dto->source]);

        // Only customers may purchase. This is the single chokepoint for order
        // creation (the cart checkout and the room-scene → order conversion both
        // funnel through here), so staff accounts are blocked on every path.
        if ($user->isStaff()) {
            throw new StaffCannotPurchaseException;
        }

        return DB::transaction(function () use ($dto, $user) {
            $fingerprint = null;

            if ($dto->idempotencyKey !== null) {
                // Serialize keyed checkout attempts per user. This closes the race
                // between two same-key requests before the unique row exists; the DB
                // uniqueness remains the final invariant.
                User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

                $fingerprint = $dto->idempotencyFingerprint();
                $existing = Order::query()
                    ->where('user_id', $user->id)
                    ->where('idempotency_key', $dto->idempotencyKey)
                    ->first();

                if ($existing !== null) {
                    if (! hash_equals((string) $existing->idempotency_fingerprint, $fingerprint)) {
                        throw new DuplicateIdempotencyKeyException($existing->id);
                    }

                    // Replay before reading the cart: the original successful attempt
                    // already cleared it, and none of its side effects may run twice.
                    return $existing->load(['items', 'shippingAddress']);
                }
            }

            $cart = $this->cartService->show($user);

            // Cart must have at least 1 item
            abort_if($cart->items->isEmpty(), 422, 'Giỏ hàng đang trống.');

            // Address must belong to the current user
            $user->addresses()->findOrFail($dto->addressId);

            // Reserve inventory for each cart item — throws InsufficientStockException on failure
            foreach ($cart->items as $item) {
                $this->reserveInventory->execute($item->variant_id, $item->quantity);
            }

            // Calculate subtotal from snapshotted prices
            $subtotal = $cart->items->sum(fn ($i) => $i->unit_price_snapshot * $i->quantity);
            $discount = 0;
            $voucherId = null;

            // Apply voucher if provided — throws VoucherExhaustedException/VoucherNotApplicableException
            if ($dto->voucherCode) {
                $result = $this->applyVoucher->execute($dto->voucherCode, (float) $subtotal, $user->id);
                $discount = $result['discount_amount'];
                $voucherId = $result['voucher_id'];
            }

            $total = max(0, $subtotal - $discount);

            // COD and fully discounted orders are confirmed at placement because neither
            // requires an online payment. Sending a zero amount to PayOS is invalid and
            // previously left a legitimate order stuck in pending_payment with a 503.
            $isCod = $dto->paymentMethod === 'cod';
            $requiresOnlinePayment = ! $isCod && bccomp((string) $total, '0', 2) > 0;

            $order = $user->orders()->create([
                'voucher_id' => $voucherId,
                'status' => $requiresOnlinePayment ? OrderStatus::PendingPayment : OrderStatus::Processing,
                'payment_method' => $dto->paymentMethod,
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'total' => $total,
                'notes' => $dto->notes,
                'idempotency_key' => $dto->idempotencyKey,
                'idempotency_fingerprint' => $fingerprint,
            ]);

            // Assign a human-friendly order code now that we have the id. Unique by
            // construction (id is globally unique). PayOS keeps using the numeric id.
            $order->order_number = sprintf('NES-%s-%04d', now()->format('ymd'), $order->id);
            $order->save();

            // Orders that do not require online payment are final at placement, so commit
            // inventory now (the same commit PayOS performs after a successful payment).
            if (! $requiresOnlinePayment) {
                foreach ($cart->items as $item) {
                    $this->commitInventory->execute($item->variant_id, $item->quantity);
                }
            }

            // Consume the voucher now that we have an order to attach the usage to.
            // Runs inside this transaction so a cap breach rolls the whole order back.
            if ($voucherId) {
                $this->consumeVoucher->execute($voucherId, $user->id, $order->id);
            }

            // Snapshot variant info + shipping address into order
            $this->snapshotOrder->execute($order, $cart, $dto->addressId);

            // Clear cart after successful checkout
            $this->cartService->clearAfterCheckout($cart);

            return $order->load(['items', 'shippingAddress']);
        });
    }

    /**
     * Cancel an order by its owner. Allowed any time BEFORE the order ships
     * (pending_payment, paid, processing) — the lecturer's requirement that a
     * customer can still cancel + be refunded while the goods haven't gone out.
     *
     * Reverses the inventory/voucher holds (via {@see reverseOrderHolds}); if the
     * order had a captured online payment, records a full refund (money-only, payout
     * stays manual) and flags admins to return the money. COD orders have no payment
     * so nothing is refunded.
     */
    public function cancel(int $orderId, User $user, ?string $reason = null): Order
    {
        Log::info('[Order] cancel', ['user_id' => $user->id, 'order_id' => $orderId]);

        return DB::transaction(function () use ($orderId, $user, $reason) {
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();

            abort_unless($user->id === $order->user_id, 403, 'Không có quyền huỷ đơn hàng này.');

            // Cancellation is idempotent for retries and concurrent duplicate requests.
            if ($order->status === OrderStatus::Cancelled) {
                return $order->load('items');
            }

            abort_unless(
                in_array($order->status, [OrderStatus::PendingPayment, OrderStatus::Paid, OrderStatus::Processing], true),
                422,
                match ($order->status) {
                    OrderStatus::Shipped => 'Đơn hàng đang được giao, không thể tự huỷ. Vui lòng liên hệ CSKH.',
                    OrderStatus::Delivered => 'Đơn hàng đã giao, không thể huỷ.',
                    default => 'Không thể huỷ đơn hàng ở trạng thái này.',
                },
            );

            $order->load('items');
            $previousStatus = $order->status->value;

            // Return inventory + voucher first (reads the CURRENT status to pick
            // release-vs-restock), THEN record the refund, THEN flip to cancelled.
            $this->reverseOrderHolds($order);

            $refund = $this->paymentService->recordCancellationRefund($order, $reason);

            $order->update(['status' => OrderStatus::Cancelled]);

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'order.cancel',
                'entity_type' => 'order',
                'entity_id' => $order->id,
                'old_values' => ['status' => $previousStatus],
                'new_values' => ['status' => OrderStatus::Cancelled->value, 'reason' => $reason, 'refund_recorded' => $refund !== null],
                'ip_address' => request()->ip(),
            ]);

            DB::afterCommit(fn () => OrderCancelledByCustomer::dispatch($order, $refund !== null));

            return $order->fresh();
        });
    }

    /**
     * Undo the inventory + voucher side-effects of an order being cancelled.
     * Inspects the order's CURRENT (pre-cancel) status: any order whose stock was
     * already COMMITTED (paid, processing or shipped — incl. confirmed COD) must be
     * restocked, while a still-pending order only held a reservation so that
     * reservation is released. The voucher use is always refunded (idempotent).
     * Must run inside the cancelling transaction.
     */
    private function reverseOrderHolds(Order $order): void
    {
        $order->loadMissing('items');

        $committed = in_array(
            $order->status,
            [OrderStatus::Paid, OrderStatus::Processing, OrderStatus::Shipped],
            true,
        );

        foreach ($order->items as $item) {
            if (! $item->variant_id) {
                continue;
            }

            if ($committed) {
                $this->restockInventory->execute($item->variant_id, $item->quantity);
            } else {
                $this->releaseInventory->execute($item->variant_id, $item->quantity);
            }
        }

        if ($order->voucher_id) {
            $this->releaseVoucher->execute($order->voucher_id, $order->id);
        }
    }

    /**
     * List orders for the authenticated user, paginated, newest first.
     */
    public function list(User $user): LengthAwarePaginator
    {
        return $user->orders()
            ->with('items')
            ->latest()
            ->paginate(10);
    }

    /**
     * Show order detail with items and shipping address.
     * Verifies ownership before returning.
     */
    public function show(int $orderId, User $user): Order
    {
        $order = Order::with(['items', 'shippingAddress'])->findOrFail($orderId);

        abort_unless($user->id === $order->user_id, 403, 'Không có quyền xem đơn hàng này.');

        return $order;
    }

    /**
     * Transition an order to a new status (admin action).
     *
     * @throws InvalidOrderTransitionException
     */
    public function transition(Order $order, string $newStatus): Order
    {
        $allowedTransitions = [
            OrderStatus::PendingPayment->value => [OrderStatus::Cancelled->value],
            OrderStatus::Paid->value => [OrderStatus::Processing->value, OrderStatus::Cancelled->value],
            // Processing covers confirmed COD orders too; allow admin cancellation
            // (inventory is restocked via reverseOrderHolds).
            OrderStatus::Processing->value => [OrderStatus::Shipped->value, OrderStatus::Cancelled->value],
            OrderStatus::Shipped->value => [OrderStatus::Delivered->value],
        ];

        $currentStatus = $order->status->value;

        if (! in_array($newStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
            throw new InvalidOrderTransitionException($currentStatus, $newStatus);
        }

        Log::info('[Order] transition', ['order_id' => $order->id, 'from' => $currentStatus, 'to' => $newStatus]);

        return DB::transaction(function () use ($order, $currentStatus, $newStatus) {
            // Cancelling must unwind inventory + voucher, just like owner cancel()
            // and the expiry sweep — otherwise reserved/sold stock leaks and voucher
            // capacity stays burned.
            if ($newStatus === OrderStatus::Cancelled->value) {
                $this->reverseOrderHolds($order);
            }

            $order->update(['status' => $newStatus]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'order.status_transition',
                'entity_type' => 'order',
                'entity_id' => $order->id,
                'old_values' => ['status' => $currentStatus],
                'new_values' => ['status' => $newStatus],
                'ip_address' => request()->ip(),
            ]);

            return $order->fresh(['items', 'shippingAddress']);
        });
    }
}

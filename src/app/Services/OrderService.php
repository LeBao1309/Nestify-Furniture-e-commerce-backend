<?php

declare(strict_types=1);

namespace App\Services;

use App\Actions\AllocateFlashSale;
use App\Actions\ApplyVoucher;
use App\Actions\CommitInventory;
use App\Actions\ConsumeVoucher;
use App\Actions\ReleaseFlashSale;
use App\Actions\ReleaseInventory;
use App\Actions\ReleaseVoucher;
use App\Actions\ReserveInventory;
use App\Actions\RestockInventory;
use App\Actions\SnapshotOrderData;
use App\DTOs\OrderCreateDTO;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderCancelledByCustomer;
use App\Exceptions\CodAmountMismatchException;
use App\Exceptions\DuplicateIdempotencyKeyException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidOrderTransitionException;
use App\Exceptions\StaffCannotPurchaseException;
use App\Exceptions\VoucherExhaustedException;
use App\Exceptions\VoucherNotApplicableException;
use App\Models\AuditLog;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Review;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderService
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly ReserveInventory $reserveInventory,
        private readonly AllocateFlashSale $allocateFlashSale,
        private readonly ApplyVoucher $applyVoucher,
        private readonly ConsumeVoucher $consumeVoucher,
        private readonly ReleaseVoucher $releaseVoucher,
        private readonly SnapshotOrderData $snapshotOrder,
        private readonly ReleaseInventory $releaseInventory,
        private readonly ReleaseFlashSale $releaseFlashSale,
        private readonly RestockInventory $restockInventory,
        private readonly CommitInventory $commitInventory,
        private readonly RefundService $refundService,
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

            // All cart mutations lock this same durable row. Holding it until the
            // order snapshot and clear are committed prevents another tab from
            // adding an item that is then deleted without being included in the order.
            $cartId = $this->cartService->getOrCreate($user)->id;
            Cart::query()->whereKey($cartId)->lockForUpdate()->firstOrFail();
            $cart = $this->cartService->show($user);

            // Cart must have at least 1 item
            abort_if($cart->items->isEmpty(), 422, 'Giỏ hàng đang trống.');

            // Address must belong to the current user
            $user->addresses()->findOrFail($dto->addressId);

            // Calculate subtotal from snapshotted prices
            $subtotal = $cart->items->sum(fn ($i) => $i->unit_price_snapshot * $i->quantity);
            $discount = 0;
            $voucherId = null;
            $voucherCode = null;

            // Apply voucher if provided — throws VoucherExhaustedException/VoucherNotApplicableException
            if ($dto->voucherCode) {
                $containsSaleItems = $cart->items->contains(fn ($item) => $item->variant->is_on_sale);
                $result = $this->applyVoucher->execute($dto->voucherCode, (float) $subtotal, $user->id, $containsSaleItems);
                $discount = $result['discount_amount'];
                $voucherId = $result['voucher_id'];
                $voucherCode = $result['voucher_code'];
            }

            $total = max(0, $subtotal - $discount);

            $isCod = $dto->paymentMethod === 'cod';
            $isZeroTotal = bccomp((string) $total, '0', 2) === 0;
            // PayOS cannot open a zero-value session, so a fully discounted PayOS
            // order is recorded as paid immediately. COD keeps its normal pending
            // collection workflow, where staff can later confirm collecting 0 ₫.
            $paymentStatus = $isZeroTotal && ! $isCod
                ? PaymentStatus::Paid
                : PaymentStatus::Pending;

            $order = $user->orders()->create([
                'voucher_id' => $voucherId,
                'voucher_code' => $voucherCode,
                'status' => OrderStatus::PendingConfirmation,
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

            Payment::create([
                'order_id' => $order->id,
                'gateway' => $dto->paymentMethod,
                'gateway_transaction_id' => null,
                'status' => $paymentStatus,
                'amount' => $total,
                'paid_amount' => 0,
                'paid_at' => $paymentStatus === PaymentStatus::Paid ? now() : null,
            ]);

            foreach ($cart->items as $item) {
                $this->allocateFlashSale->execute(
                    $order->id,
                    $item->variant_id,
                    $item->quantity,
                    (string) $item->unit_price_snapshot,
                );
                $this->reserveInventory->execute(
                    $item->variant_id,
                    $item->quantity,
                    "order:{$order->id}:reserve:{$item->variant_id}",
                    $order->id,
                    'checkout',
                );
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

            return $order->load(['items', 'shippingAddress', 'latestPayment']);
        }, 3);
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
                in_array($order->status, [OrderStatus::PendingConfirmation, OrderStatus::PendingPayment, OrderStatus::Paid, OrderStatus::Processing], true),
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

            $refund = $this->refundService->requestForCancellation($order, $reason, $user);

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
        }, 3);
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

        $payment = Payment::query()->where('order_id', $order->id)->latest('id')->lockForUpdate()->first();
        $committed = $payment?->status === PaymentStatus::Paid || in_array(
            $order->status,
            [OrderStatus::Paid, OrderStatus::Processing, OrderStatus::Shipped, OrderStatus::DeliveryFailed, OrderStatus::ReturnedToStore],
            true,
        );

        foreach ($order->items as $item) {
            if (! $item->variant_id) {
                continue;
            }

            $this->releaseFlashSale->execute($order->id, $item->variant_id);

            if ($committed) {
                $this->restockInventory->execute($item->variant_id, $item->quantity, "order:{$order->id}:restock:{$item->variant_id}", $order->id, 'order_cancelled');
            } else {
                $this->releaseInventory->execute($item->variant_id, $item->quantity, "order:{$order->id}:release:{$item->variant_id}", $order->id, 'order_cancelled');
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
            ->with(['items', 'latestPayment', 'returnRequest'])
            ->latest()
            ->paginate(10);
    }

    /**
     * Show order detail with items and shipping address.
     * Verifies ownership before returning.
     */
    public function show(int $orderId, User $user): Order
    {
        $order = Order::with(['items.variant', 'shippingAddress', 'latestPayment', 'returnRequest', 'refunds.payoutDetail'])->findOrFail($orderId);

        abort_unless($user->id === $order->user_id, 403, 'Không có quyền xem đơn hàng này.');

        $reviewsByProduct = Review::query()
            ->where('user_id', $user->id)
            ->whereIn('product_id', $order->items->pluck('variant.product_id')->filter()->unique())
            ->get()
            ->keyBy('product_id');

        foreach ($order->items as $item) {
            $item->setRelation('customerReview', $reviewsByProduct->get($item->variant?->product_id));
        }

        return $order;
    }

    /**
     * Transition an order to a new status (admin action).
     *
     * @throws InvalidOrderTransitionException
     */
    public function transition(Order $order, string $newStatus, array $metadata = []): Order
    {
        $allowedTransitions = [
            OrderStatus::PendingConfirmation->value => [OrderStatus::Processing->value, OrderStatus::Cancelled->value],
            OrderStatus::PendingPayment->value => [OrderStatus::Cancelled->value],
            OrderStatus::Paid->value => [OrderStatus::Processing->value, OrderStatus::Cancelled->value],
            // Processing covers confirmed COD orders too; allow admin cancellation
            // (inventory is restocked via reverseOrderHolds).
            OrderStatus::Processing->value => [OrderStatus::Shipped->value, OrderStatus::Cancelled->value],
            OrderStatus::Shipped->value => [OrderStatus::Delivered->value, OrderStatus::DeliveryFailed->value],
            OrderStatus::DeliveryFailed->value => [OrderStatus::ReturnedToStore->value],
            OrderStatus::ReturnedToStore->value => [OrderStatus::Cancelled->value],
        ];

        $currentStatus = $order->status->value;

        if (! in_array($newStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
            throw new InvalidOrderTransitionException($currentStatus, $newStatus);
        }

        Log::info('[Order] transition', ['order_id' => $order->id, 'from' => $currentStatus, 'to' => $newStatus]);

        return DB::transaction(function () use ($order, $currentStatus, $newStatus, $metadata) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->status->value !== $currentStatus) {
                throw new InvalidOrderTransitionException($order->status->value, $newStatus);
            }
            $payment = Payment::query()->where('order_id', $order->id)->latest('id')->lockForUpdate()->first();

            if ($newStatus === OrderStatus::Processing->value) {
                $paymentReady = $currentStatus === OrderStatus::Paid->value
                    || $payment?->status === PaymentStatus::Waived || match ($order->payment_method) {
                        'payos' => $payment?->status === PaymentStatus::Paid,
                        'cod' => $payment?->status === PaymentStatus::Pending,
                        default => false,
                    };
                if (! $paymentReady) {
                    throw new InvalidOrderTransitionException($currentStatus, $newStatus);
                }

                $needsConfirmationCommit = $payment !== null
                    && ($payment->gateway === 'cod' || bccomp((string) $payment->amount, '0', 2) === 0);
                if ($currentStatus !== OrderStatus::Paid->value && $needsConfirmationCommit) {
                    $order->loadMissing('items');
                    foreach ($order->items as $item) {
                        if ($item->variant_id) {
                            $this->commitInventory->execute($item->variant_id, $item->quantity, "order:{$order->id}:sale:{$item->variant_id}", $order->id, 'order_confirmed');
                        }
                    }
                }
            }

            if ($newStatus === OrderStatus::Delivered->value
                && ! in_array($payment?->status, [PaymentStatus::Paid, PaymentStatus::Waived], true)) {
                throw new InvalidOrderTransitionException($currentStatus, $newStatus);
            }

            // Physical stock becomes available again as soon as staff confirms the
            // failed shipment is back at the store. The movement key is shared with
            // cancellation so the later terminal transition cannot restock twice.
            if ($newStatus === OrderStatus::ReturnedToStore->value) {
                $order->loadMissing('items');
                foreach ($order->items as $item) {
                    if ($item->variant_id) {
                        $this->restockInventory->execute($item->variant_id, $item->quantity, "order:{$order->id}:restock:{$item->variant_id}", $order->id, 'returned_to_store');
                    }
                }
            }

            // Cancelling must unwind inventory + voucher, just like owner cancel()
            // and the expiry sweep — otherwise reserved/sold stock leaks and voucher
            // capacity stays burned.
            if ($newStatus === OrderStatus::Cancelled->value) {
                $this->reverseOrderHolds($order);
                $refund = $this->refundService->requestForCancellation($order, $metadata['reason'] ?? null, auth()->user());
            } else {
                $refund = null;
            }

            $timestamps = match ($newStatus) {
                OrderStatus::Shipped->value => [
                    'shipped_at' => now(),
                    'carrier_name' => $metadata['carrier_name'] ?? null,
                    'tracking_number' => $metadata['tracking_number'] ?? null,
                ],
                OrderStatus::Delivered->value => ['delivered_at' => now()],
                OrderStatus::DeliveryFailed->value => ['delivery_failed_at' => now()],
                OrderStatus::ReturnedToStore->value => ['returned_to_store_at' => now()],
                default => [],
            };
            $order->update(['status' => $newStatus] + $timestamps);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => $newStatus === OrderStatus::Cancelled->value ? 'order.cancel' : 'order.status_transition',
                'entity_type' => 'order',
                'entity_id' => $order->id,
                'old_values' => ['status' => $currentStatus],
                'new_values' => ['status' => $newStatus] + ($newStatus === OrderStatus::Shipped->value ? [
                    'carrier_name' => $metadata['carrier_name'] ?? null,
                    'tracking_number' => $metadata['tracking_number'] ?? null,
                ] : []) + ($newStatus === OrderStatus::DeliveryFailed->value ? [
                    'reason' => $metadata['reason'] ?? null,
                ] : []) + ($newStatus === OrderStatus::Cancelled->value ? [
                    'reason' => $metadata['reason'] ?? null,
                    'refund_recorded' => $refund !== null,
                ] : []),
                'ip_address' => request()->ip(),
            ]);

            return $order->fresh(['items', 'shippingAddress', 'latestPayment']);
        }, 3);
    }

    /**
     * Update carrier evidence for an order that is already in transit without
     * changing its fulfillment status. Identical retries are a no-op.
     */
    public function updateShipmentMetadata(Order $order, string $carrierName, string $trackingNumber): Order
    {
        return DB::transaction(function () use ($order, $carrierName, $trackingNumber) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            abort_if($order->status !== OrderStatus::Shipped, 409, 'Chỉ có thể cập nhật vận đơn khi đơn hàng đang được giao.');

            if ($order->carrier_name === $carrierName && $order->tracking_number === $trackingNumber) {
                return $order->load(['items', 'shippingAddress', 'latestPayment']);
            }

            $oldValues = [
                'carrier_name' => $order->carrier_name,
                'tracking_number' => $order->tracking_number,
            ];

            $order->update([
                'carrier_name' => $carrierName,
                'tracking_number' => $trackingNumber,
            ]);

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'order.shipment_metadata_updated',
                'entity_type' => 'order',
                'entity_id' => $order->id,
                'old_values' => $oldValues,
                'new_values' => [
                    'carrier_name' => $carrierName,
                    'tracking_number' => $trackingNumber,
                ],
                'ip_address' => request()->ip(),
            ]);

            return $order->fresh(['items', 'shippingAddress', 'latestPayment']);
        }, 3);
    }

    public function confirmCodDeliveryAndCollect(Order $order, string $collectedAmount): Order
    {
        return DB::transaction(function () use ($order, $collectedAmount) {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->where('order_id', $order->id)->latest('id')->lockForUpdate()->firstOrFail();

            if ($order->status === OrderStatus::Delivered && $payment->status === PaymentStatus::Paid) {
                if (bccomp($collectedAmount, (string) $payment->amount, 2) !== 0) {
                    throw new CodAmountMismatchException;
                }

                return $order->load(['items', 'shippingAddress', 'latestPayment']);
            }

            if (! in_array($order->status, [OrderStatus::Shipped, OrderStatus::Delivered], true)
                || $order->payment_method !== 'cod'
                || $payment->gateway !== 'cod'
                || $payment->status !== PaymentStatus::Pending) {
                throw new InvalidOrderTransitionException($order->status->value, OrderStatus::Delivered->value);
            }

            if (bccomp($collectedAmount, (string) $payment->amount, 2) !== 0) {
                throw new CodAmountMismatchException;
            }

            $now = now();
            $payment->update([
                'status' => PaymentStatus::Paid,
                'paid_amount' => $payment->amount,
                'paid_at' => $now,
                'confirmed_by' => auth()->id(),
                'terminal_reason' => null,
            ]);
            $previousOrderStatus = $order->status;
            if ($order->status === OrderStatus::Shipped) {
                $order->update(['status' => OrderStatus::Delivered, 'delivered_at' => $now]);
            }

            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'order.cod_collected',
                'entity_type' => 'order',
                'entity_id' => $order->id,
                'old_values' => ['status' => $previousOrderStatus->value, 'payment_status' => PaymentStatus::Pending->value],
                'new_values' => ['status' => OrderStatus::Delivered->value, 'payment_status' => PaymentStatus::Paid->value, 'collected_amount' => (float) $payment->amount],
                'ip_address' => request()->ip(),
            ]);

            return $order->fresh(['items', 'shippingAddress', 'latestPayment']);
        }, 3);
    }
}

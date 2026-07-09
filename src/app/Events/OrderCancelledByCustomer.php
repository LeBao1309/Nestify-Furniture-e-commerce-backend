<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a customer cancels their own order before it ships. Carries whether
 * an online payment was captured (so a manual refund payout is owed) — admins are
 * notified to return the money via the PayOS dashboard.
 */
class OrderCancelledByCustomer
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly bool $refundOwed,
    ) {}
}

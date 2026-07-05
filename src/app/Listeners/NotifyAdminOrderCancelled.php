<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\OrderCancelledByCustomer;
use App\Models\User;
use App\Notifications\OrderCancelledNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

/**
 * Notify staff who can process refunds when a customer cancels an order, so a
 * paid order's manual refund payout isn't missed.
 */
class NotifyAdminOrderCancelled implements ShouldQueue
{
    public function handle(OrderCancelledByCustomer $event): void
    {
        $admins = User::whereHas('roles.permissions', fn ($q) => $q->where('slug', 'refund'))->get();

        if ($admins->isNotEmpty()) {
            Notification::send($admins, new OrderCancelledNotification($event->order, $event->refundOwed));
        }
    }
}

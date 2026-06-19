<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\OrderPaid;
use App\Notifications\OrderConfirmedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendOrderPaidNotification implements ShouldQueue
{
    public function handle(OrderPaid $event): void
    {
        $event->order->loadMissing(['items', 'user']);

        $event->order->user?->notify(new OrderConfirmedNotification($event->order));
    }
}

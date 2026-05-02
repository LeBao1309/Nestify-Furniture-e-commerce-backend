<?php
namespace App\Observers;
use App\Models\Order;
use App\Enums\OrderStatus;
use App\Events\OrderPaid;

class OrderObserver
{
    public function updated(Order $order): void
    {
        if ($order->wasChanged('status') && $order->status === OrderStatus::Paid) {
            OrderPaid::dispatch($order);
        }
    }
}

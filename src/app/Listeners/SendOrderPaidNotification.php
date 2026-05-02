<?php
namespace App\Listeners;
use App\Events\OrderPaid;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendOrderPaidNotification implements ShouldQueue
{
    public function handle(OrderPaid $event): void
    {
        // TODO
    }
}

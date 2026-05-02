<?php
namespace App\Listeners;
use App\Events\VariantRestocked;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendRestockNotifications implements ShouldQueue
{
    public function handle(VariantRestocked $event): void
    {
        // TODO
    }
}

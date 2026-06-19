<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\VariantRestocked;
use App\Models\User;
use App\Notifications\RestockNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

class SendRestockNotifications implements ShouldQueue
{
    public function handle(VariantRestocked $event): void
    {
        // Notify users who wishlisted this variant AND opted in to restock alerts.
        $users = User::whereHas('wishlist.items', function ($q) use ($event) {
            $q->where('variant_id', $event->variant->id)
              ->where('notify_on_restock', true);
        })->get();

        if ($users->isNotEmpty()) {
            Notification::send($users, new RestockNotification($event->variant));
        }
    }
}

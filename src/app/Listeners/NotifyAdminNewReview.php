<?php

namespace App\Listeners;

use App\Events\ReviewSubmitted;
use App\Models\User;
use App\Notifications\NewReviewSubmittedNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

class NotifyAdminNewReview implements ShouldQueue
{
    public function handle(ReviewSubmitted $event): void
    {
        $admins = User::whereHas('roles.permissions', fn ($q) => $q->where('slug', 'moderate_reviews'))->get();

        if ($admins->isNotEmpty()) {
            Notification::send($admins, new NewReviewSubmittedNotification($event->review));
        }
    }
}

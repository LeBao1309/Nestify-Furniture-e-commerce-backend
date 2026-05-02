<?php
namespace App\Listeners;
use App\Events\ReviewSubmitted;
use Illuminate\Contracts\Queue\ShouldQueue;

class NotifyAdminNewReview implements ShouldQueue
{
    public function handle(ReviewSubmitted $event): void
    {
        // TODO
    }
}

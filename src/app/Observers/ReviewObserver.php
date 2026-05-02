<?php
namespace App\Observers;
use App\Models\Review;
use App\Models\OutboxEvent;
use App\Enums\ReviewStatus;
use App\Enums\EventType;

class ReviewObserver
{
    public function updated(Review $review): void
    {
        if ($review->wasChanged('status') && $review->status === ReviewStatus::Approved) {
            OutboxEvent::create([
                'entity_type' => 'review',
                'entity_id'   => $review->id,
                'event_type'  => EventType::Updated->value,
            ]);
        }
    }
}

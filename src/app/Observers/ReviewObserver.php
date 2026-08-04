<?php

namespace App\Observers;

use App\Enums\EventType;
use App\Enums\ReviewStatus;
use App\Models\OutboxEvent;
use App\Models\Review;

class ReviewObserver
{
    public function created(Review $review): void
    {
        if ($review->status === ReviewStatus::Approved) {
            OutboxEvent::create([
                'entity_type' => 'review',
                'entity_id' => $review->id,
                'event_type' => EventType::Created->value,
            ]);
        }
    }

    public function updated(Review $review): void
    {
        if ($review->wasChanged('status') && $review->status === ReviewStatus::Approved) {
            OutboxEvent::create([
                'entity_type' => 'review',
                'entity_id' => $review->id,
                'event_type' => EventType::Updated->value,
            ]);
        }
    }
}

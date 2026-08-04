<?php

namespace App\Models;

use App\Enums\ReviewStatus;
use App\Observers\ReviewObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy(ReviewObserver::class)]
class Review extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id', 'user_id', 'order_id', 'rating', 'title', 'body', 'status',
        'color_accuracy', 'size_fit', 'material_quality', 'delivery_experience',
        'usage_duration', 'moderation_flags',
    ];

    protected $casts = [
        'status' => ReviewStatus::class,
        'rating' => 'integer',
        'material_quality' => 'integer',
        'delivery_experience' => 'integer',
        'moderation_flags' => 'array',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeApproved($query)
    {
        return $query->where('status', ReviewStatus::Approved);
    }
}

<?php

namespace App\Models;

use App\Enums\ReturnReasonCategory;
use App\Enums\ReturnRequestStatus;
use Illuminate\Database\Eloquent\Model;

class ReturnRequest extends Model
{
    protected $fillable = [
        'order_id', 'user_id', 'status', 'reason_category', 'reason', 'resolution_note', 'reviewed_by', 'reviewed_at',
        'return_carrier', 'return_tracking_number', 'shipped_at', 'inspection_note', 'received_at', 'restocked_at',
        'refund_amount', 'refund_recorded_at', 'refund_reference', 'completed_at',
    ];

    protected $casts = [
        'status' => ReturnRequestStatus::class,
        'reason_category' => ReturnReasonCategory::class,
        'reviewed_at' => 'datetime',
        'shipped_at' => 'datetime',
        'received_at' => 'datetime',
        'restocked_at' => 'datetime',
        'refund_amount' => 'decimal:2',
        'refund_recorded_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}

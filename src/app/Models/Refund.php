<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Refund extends Model
{
    protected $fillable = [
        'order_id', 'payment_id', 'amount', 'currency', 'status', 'reason',
        'idempotency_key', 'request_fingerprint', 'external_reference',
        'requested_by', 'completed_by', 'failed_by', 'requested_at', 'processing_at',
        'completed_at', 'failed_at', 'needs_review_at', 'failure_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'status' => RefundStatus::class,
        'requested_at' => 'datetime',
        'processing_at' => 'datetime',
        'completed_at' => 'datetime',
        'failed_at' => 'datetime',
        'needs_review_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function payoutDetail(): HasOne
    {
        return $this->hasOne(RefundPayoutDetail::class);
    }
}

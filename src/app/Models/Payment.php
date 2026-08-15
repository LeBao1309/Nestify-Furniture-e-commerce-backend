<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'order_id', 'gateway', 'gateway_transaction_id', 'status', 'amount', 'refunded_amount', 'raw_response',
        'manual_refund_completed_at', 'manual_refund_completed_by', 'manual_refund_reference', 'manual_refund_note',
    ];

    protected $casts = [
        'status'          => PaymentStatus::class,
        'amount'          => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'manual_refund_completed_at' => 'datetime',
        'raw_response'    => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}

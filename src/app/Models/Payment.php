<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $fillable = [
        'order_id', 'gateway', 'gateway_transaction_id', 'gateway_order_code', 'gateway_payment_link_id', 'status', 'terminal_reason', 'amount', 'paid_amount',
        'paid_at', 'reconciled_at', 'refunded_at', 'confirmed_by', 'refunded_amount', 'raw_response',
        'manual_refund_completed_at', 'manual_refund_completed_by', 'manual_refund_reference', 'manual_refund_note',
    ];

    protected $casts = [
        'status'          => PaymentStatus::class,
        'amount'          => 'decimal:2',
        'paid_amount'     => 'decimal:2',
        'paid_at'         => 'datetime',
        'reconciled_at'   => 'datetime',
        'refunded_at'     => 'datetime',
        'refunded_amount' => 'decimal:2',
        'manual_refund_completed_at' => 'datetime',
        'raw_response'    => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function refundPendingAmount(): string
    {
        $statuses = array_map(fn (RefundStatus $status) => $status->value, RefundStatus::openObligation());
        $total = $this->refunds()->whereIn('status', $statuses)->sum('amount');
        return bcadd((string) $total, '0', 2);
    }

    public function refundableAmount(): string
    {
        $remaining = bcsub(bcsub((string) $this->paid_amount, (string) $this->refunded_amount, 2), $this->refundPendingAmount(), 2);
        return bccomp($remaining, '0', 2) < 0 ? '0.00' : $remaining;
    }
}

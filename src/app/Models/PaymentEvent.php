<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentEvent extends Model
{
    protected $fillable = ['payment_id', 'order_id', 'gateway', 'gateway_transaction_id', 'gateway_transaction_reference', 'gateway_payment_link_id', 'gateway_order_code', 'amount', 'currency', 'event_type', 'occurred_at', 'safe_metadata'];
    protected $casts = ['amount' => 'decimal:2', 'occurred_at' => 'datetime', 'safe_metadata' => 'array'];
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function payment(): BelongsTo { return $this->belongsTo(Payment::class); }
}

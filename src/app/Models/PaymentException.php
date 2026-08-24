<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentException extends Model
{
    protected $fillable = ['payment_event_id', 'payment_id', 'order_id', 'refund_id', 'type', 'status', 'reason', 'resolution', 'resolution_note', 'resolved_by', 'resolved_at'];
    protected $casts = ['resolved_at' => 'datetime'];
    public function event(): BelongsTo { return $this->belongsTo(PaymentEvent::class, 'payment_event_id'); }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function payment(): BelongsTo { return $this->belongsTo(Payment::class); }
    public function refund(): BelongsTo { return $this->belongsTo(Refund::class); }
    public function resolvedBy(): BelongsTo { return $this->belongsTo(User::class, 'resolved_by'); }
}

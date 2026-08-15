<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'voucher_id', 'order_number', 'status', 'payment_method', 'subtotal', 'discount_amount', 'total', 'notes', 'idempotency_key', 'idempotency_fingerprint', 'payment_url', 'payment_session_expires_at'];

    protected $hidden = ['idempotency_key', 'idempotency_fingerprint', 'payment_url', 'payment_session_expires_at'];

    protected $casts = ['status' => OrderStatus::class, 'subtotal' => 'decimal:2', 'discount_amount' => 'decimal:2', 'total' => 'decimal:2', 'payment_session_expires_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function voucher()
    {
        return $this->belongsTo(Voucher::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function shippingAddress()
    {
        return $this->hasOne(OrderShippingAddress::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function cancellationAudit(): HasOne
    {
        return $this->hasOne(AuditLog::class, 'entity_id')
            ->where('entity_type', 'order')
            ->where('action', 'order.cancel')
            ->latestOfMany();
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function scopePendingPayment($query)
    {
        return $query->where('status', OrderStatus::PendingPayment);
    }

    public function scopeExpired($query)
    {
        return $query->pendingPayment()->where('created_at', '<', now()->subMinutes(30));
    }
}

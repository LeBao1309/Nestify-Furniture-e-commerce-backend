<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'voucher_id', 'voucher_code', 'order_number', 'status', 'payment_method', 'subtotal', 'discount_amount', 'total', 'notes', 'carrier_name', 'tracking_number', 'shipped_at', 'delivered_at', 'delivery_failed_at', 'returned_to_store_at', 'idempotency_key', 'idempotency_fingerprint', 'payment_url', 'payment_session_expires_at'];

    protected $hidden = ['idempotency_key', 'idempotency_fingerprint', 'payment_url', 'payment_session_expires_at'];

    protected $casts = ['status' => OrderStatus::class, 'subtotal' => 'decimal:2', 'discount_amount' => 'decimal:2', 'total' => 'decimal:2', 'payment_session_expires_at' => 'datetime', 'shipped_at' => 'datetime', 'delivered_at' => 'datetime', 'delivery_failed_at' => 'datetime', 'returned_to_store_at' => 'datetime'];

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

    public function deliveryFailureAudit(): HasOne
    {
        return $this->hasOne(AuditLog::class, 'entity_id')
            ->where('entity_type', 'order')
            ->where('action', 'order.status_transition')
            ->where('new_values->status', OrderStatus::DeliveryFailed->value)
            ->latestOfMany();
    }

    public function statusAudits(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'entity_id')
            ->where('entity_type', 'order')
            ->whereIn('action', ['order.status_transition', 'order.cancel', 'order.cod_collected'])
            ->oldest();
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }

    public function returnRequest(): HasOne
    {
        return $this->hasOne(ReturnRequest::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function paymentExceptions(): HasMany
    {
        return $this->hasMany(PaymentException::class);
    }

    public function paymentEvents(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    public function scopePendingPayment($query)
    {
        return $query->where('status', OrderStatus::PendingPayment);
    }

    public function scopeExpired($query)
    {
        return $query->where(function ($query) {
            $query->where('status', OrderStatus::PendingPayment)
                ->orWhere(function ($query) {
                    $query->where('status', OrderStatus::PendingConfirmation)
                        ->where('payment_method', 'payos')
                        ->whereHas('latestPayment', fn ($payment) => $payment->whereIn('status', ['pending', 'failed']));
                });
        })->where('created_at', '<', now()->subMinutes(30));
    }
}

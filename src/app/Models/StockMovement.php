<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $fillable = [
        'variant_id', 'order_id', 'actor_id', 'type', 'quantity_delta', 'stock_before', 'stock_after',
        'reserved_before', 'reserved_after', 'reason', 'reference', 'idempotency_key',
    ];

    protected $casts = [
        'quantity_delta' => 'integer',
        'stock_before' => 'integer',
        'stock_after' => 'integer',
        'reserved_before' => 'integer',
        'reserved_after' => 'integer',
    ];

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class);
    }
}

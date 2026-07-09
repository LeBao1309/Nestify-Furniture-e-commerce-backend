<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItem extends Model
{
    protected $fillable = ['cart_id', 'variant_id', 'room_scene_id', 'quantity', 'unit_price_snapshot'];

    protected $casts = [
        'unit_price_snapshot' => 'decimal:2',
        'quantity'            => 'integer',
    ];

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(RoomScene::class, 'room_scene_id');
    }
}

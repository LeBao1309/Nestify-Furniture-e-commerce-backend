<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = ['order_id', 'variant_id', 'room_scene_id', 'unit_price', 'quantity', 'variant_snapshot', 'room_snapshot'];

    protected $casts = [
        'unit_price'        => 'decimal:2',
        'quantity'          => 'integer',
        'variant_snapshot'  => 'array',
        'room_snapshot'     => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function roomScene(): BelongsTo
    {
        return $this->belongsTo(RoomScene::class, 'room_scene_id');
    }
}

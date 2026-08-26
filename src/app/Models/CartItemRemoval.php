<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CartItemRemoval extends Model
{
    protected $fillable = [
        'user_id', 'cart_id', 'variant_id', 'room_scene_id', 'quantity',
        'unit_price_snapshot', 'token_hash', 'expires_at', 'restored_at',
    ];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price_snapshot' => 'decimal:2',
        'expires_at' => 'datetime',
        'restored_at' => 'datetime',
    ];
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FlashSaleAllocation extends Model
{
    protected $fillable = ['order_id', 'variant_id', 'quantity', 'status', 'released_at'];

    protected $casts = ['released_at' => 'datetime'];
}

<?php

declare(strict_types=1);

namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class OrderShippingAddress extends Model
{
    protected $fillable = ['order_id','recipient_name','phone','address_line1','address_line2','city','province','postal_code'];
    public function order() { return $this->belongsTo(Order::class); }
}

<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $fillable = ['order_id','variant_id','unit_price','quantity','variant_snapshot'];
    protected $casts    = ['unit_price' => 'decimal:2', 'variant_snapshot' => 'array'];

    public function order()   { return $this->belongsTo(Order::class); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}

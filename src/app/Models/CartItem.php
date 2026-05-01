<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class CartItem extends Model
{
    protected $fillable = ['cart_id','variant_id','quantity','unit_price_snapshot'];
    protected $casts    = ['unit_price_snapshot' => 'decimal:2'];

    public function cart()    { return $this->belongsTo(Cart::class); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}

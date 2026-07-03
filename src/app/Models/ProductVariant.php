<?php
namespace App\Models;
use App\Observers\ProductVariantObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

#[ObservedBy(ProductVariantObserver::class)]
class ProductVariant extends Model
{
    use HasFactory;
    protected $fillable = ['product_id','sku','name','attributes','options_key','price','stock_quantity','reserved_quantity','model_3d_url','is_active'];
    protected $casts    = ['attributes' => 'array', 'price' => 'decimal:2', 'is_active' => 'boolean'];

    public function product()        { return $this->belongsTo(Product::class); }
    public function cartItems()      { return $this->hasMany(CartItem::class, 'variant_id'); }
    public function wishlistItems()  { return $this->hasMany(WishlistItem::class, 'variant_id'); }
    public function orderItems()     { return $this->hasMany(OrderItem::class, 'variant_id'); }
    public function roomSceneItems() { return $this->hasMany(RoomSceneItem::class, 'variant_id'); }

    public function getAvailableStockAttribute(): int
    {
        return $this->stock_quantity - $this->reserved_quantity;
    }
    public function scopeActive($query) { return $query->where('is_active', true); }
    public function scopeInStock($query) { return $query->whereRaw('stock_quantity - reserved_quantity > 0'); }
}

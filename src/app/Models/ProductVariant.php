<?php

namespace App\Models;

use App\Observers\ProductVariantObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[ObservedBy(ProductVariantObserver::class)]
class ProductVariant extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id', 'sku', 'name', 'attributes', 'options_key', 'price',
        'sale_price', 'sale_starts_at', 'sale_ends_at',
        'flash_sale_enabled', 'flash_sale_stock', 'flash_sale_reserved_quantity', 'flash_sale_limit_per_order',
        'stock_quantity', 'reserved_quantity', 'model_3d_url', 'model_3d_key',
        'model_source_bounds', 'model_axis_map', 'model_reference_dimension',
        'model_reference_axis', 'model_reference_value_cm', 'model_scale_factor',
        'width_cm', 'height_cm', 'depth_cm', 'model_scaled_at', 'is_active',
    ];

    protected $casts = [
        'attributes' => 'array',
        'price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'sale_starts_at' => 'datetime',
        'sale_ends_at' => 'datetime',
        'flash_sale_enabled' => 'boolean',
        'model_source_bounds' => 'array',
        'model_axis_map' => 'array',
        'model_reference_value_cm' => 'decimal:2',
        'model_scale_factor' => 'decimal:8',
        'width_cm' => 'decimal:2',
        'height_cm' => 'decimal:2',
        'depth_cm' => 'decimal:2',
        'model_scaled_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function cartItems()
    {
        return $this->hasMany(CartItem::class, 'variant_id');
    }

    public function wishlistItems()
    {
        return $this->hasMany(WishlistItem::class, 'variant_id');
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class, 'variant_id');
    }

    public function roomSceneItems()
    {
        return $this->hasMany(RoomSceneItem::class, 'variant_id');
    }

    public function getAvailableStockAttribute(): int
    {
        return $this->stock_quantity - $this->reserved_quantity;
    }

    public function getIsOnSaleAttribute(): bool
    {
        return $this->sale_price !== null
            && ($this->sale_starts_at === null || $this->sale_starts_at->isPast())
            && ($this->sale_ends_at === null || $this->sale_ends_at->isFuture())
            && (! $this->flash_sale_enabled || $this->flash_sale_remaining > 0);
    }

    public function getIsFlashSaleAttribute(): bool
    {
        return $this->flash_sale_enabled && $this->is_on_sale;
    }

    public function getFlashSaleRemainingAttribute(): int
    {
        if (! $this->flash_sale_enabled || $this->flash_sale_stock === null) {
            return 0;
        }

        return max(0, (int) $this->flash_sale_stock - (int) $this->flash_sale_reserved_quantity);
    }

    public function getCurrentPriceAttribute(): string
    {
        return $this->is_on_sale ? (string) $this->sale_price : (string) $this->price;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeInStock($query)
    {
        return $query->whereRaw('stock_quantity - reserved_quantity > 0');
    }
}

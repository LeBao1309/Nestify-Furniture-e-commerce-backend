<?php
namespace App\Models;
use App\Enums\ProductStatus;
use App\Observers\ProductObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

#[ObservedBy(ProductObserver::class)]
class Product extends Model
{
    use HasFactory;
    protected $fillable = ['category_id','name','slug','description','meta_title','meta_description','focus_keyword','attributes','variant_options','status','is_featured','featured_position'];
    protected $casts    = ['attributes' => 'array', 'variant_options' => 'array', 'status' => ProductStatus::class, 'min_price' => 'decimal:2', 'is_featured' => 'boolean', 'featured_position' => 'integer'];

    /**
     * Recompute the denormalised lowest active-variant price and persist it
     * without firing model events (avoids observer recursion / spurious outbox
     * events). Called by ProductVariantObserver whenever a variant changes.
     */
    public function refreshMinPrice(): void
    {
        $min = $this->variants()->where('is_active', true)->min('price');
        $this->newQuery()->whereKey($this->getKey())->update(['min_price' => $min]);
    }

    public function category()      { return $this->belongsTo(Category::class); }
    public function variants()      { return $this->hasMany(ProductVariant::class); }
    public function media()         { return $this->hasMany(ProductMedia::class)->with('asset')->orderBy('sort_order'); }
    public function reviews()       { return $this->hasMany(Review::class); }
    public function seoDraft()      { return $this->hasOne(ProductSeoDraft::class); }
    public function outboxEvents()  { return $this->morphMany(OutboxEvent::class, 'entity'); }
    public function collections()   { return $this->belongsToMany(CuratedCollection::class, 'collection_product', 'product_id', 'collection_id')->withPivot('position')->withTimestamps(); }

    public function scopeActive($query)    { return $query->where('status', ProductStatus::Active); }
    public function scopeSearch($query, string $term) {
        return $query->whereRaw("search_vector @@ to_tsquery('simple', ?)", [$term]);
    }
}

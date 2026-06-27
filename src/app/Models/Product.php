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
    protected $fillable = ['category_id','name','slug','description','meta_title','meta_description','focus_keyword','attributes','variant_options','status'];
    protected $casts    = ['attributes' => 'array', 'variant_options' => 'array', 'status' => ProductStatus::class];

    public function category()      { return $this->belongsTo(Category::class); }
    public function variants()      { return $this->hasMany(ProductVariant::class); }
    public function media()         { return $this->hasMany(ProductMedia::class)->orderBy('sort_order'); }
    public function reviews()       { return $this->hasMany(Review::class); }
    public function outboxEvents()  { return $this->morphMany(OutboxEvent::class, 'entity'); }

    public function scopeActive($query)    { return $query->where('status', ProductStatus::Active); }
    public function scopeSearch($query, string $term) {
        return $query->whereRaw("search_vector @@ to_tsquery('simple', ?)", [$term]);
    }
}

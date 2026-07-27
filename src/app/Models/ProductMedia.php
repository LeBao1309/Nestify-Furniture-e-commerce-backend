<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductMedia extends Model
{
    // Media Library refactor: product_media is now a junction. url/type/cloudinary_id
    // moved to media_assets (reached via the `asset` relation); this row only carries
    // the attachment (which product/variant, ordering, and the asset FK).
    protected $fillable = [
        'product_id',
        'variant_id',     // nullable — NULL = agnostic (all variants); set = one variant
        'is_thumbnail',
        'media_asset_id',
        'sort_order',
    ];

    protected $casts = ['is_thumbnail' => 'boolean'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'media_asset_id');
    }
}

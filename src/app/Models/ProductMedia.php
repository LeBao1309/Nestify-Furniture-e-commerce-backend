<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MediaType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductMedia extends Model
{
    protected $fillable = [
        'product_id',
        'cloudinary_id',  // internal — used for Cloudinary API calls, NOT exposed via API
        'url',
        'type',
        'sort_order',
    ];

    protected $casts = [
        'type' => MediaType::class,
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

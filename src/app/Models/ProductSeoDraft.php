<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A staged, AI-generated SEO draft awaiting admin review. Written by the bulk
 * generation job; copied onto the product only when the admin applies it.
 */
class ProductSeoDraft extends Model
{
    protected $fillable = [
        'product_id', 'batch_id', 'status',
        'description', 'meta_title', 'meta_description', 'focus_keyword',
        'error', 'generated_at',
    ];

    protected $casts = ['generated_at' => 'datetime'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}

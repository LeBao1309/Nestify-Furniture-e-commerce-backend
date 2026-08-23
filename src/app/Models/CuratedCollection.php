<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CuratedCollection extends Model
{
    use HasFactory;

    protected $table = 'collections';

    protected $fillable = ['name', 'slug', 'description', 'is_active', 'show_on_home', 'position'];

    protected $casts = ['is_active' => 'boolean', 'show_on_home' => 'boolean', 'position' => 'integer'];

    public function products()
    {
        return $this->belongsToMany(Product::class, 'collection_product', 'collection_id', 'product_id')
            ->withPivot('position')->withTimestamps()->orderByPivot('position');
    }
}

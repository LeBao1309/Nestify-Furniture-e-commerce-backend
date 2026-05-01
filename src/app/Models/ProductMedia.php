<?php
namespace App\Models;
use App\Enums\MediaType;
use Illuminate\Database\Eloquent\Model;

class ProductMedia extends Model
{
    protected $fillable = ['product_id','url','type','position','alt_text'];
    protected $casts    = ['type' => MediaType::class];
    public function product() { return $this->belongsTo(Product::class); }
}

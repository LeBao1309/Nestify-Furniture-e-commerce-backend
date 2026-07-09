<?php
declare(strict_types=1);
namespace App\Models;

use App\Enums\MediaType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MediaAsset extends Model
{
    use HasFactory;

    protected $fillable = ['cloudinary_id','url','type','alt_text','width','height','bytes','original_filename'];
    protected $casts = ['type' => MediaType::class];

    public function attachments(): HasMany
    {
        return $this->hasMany(ProductMedia::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /** Number of places (product attachments + categories) referencing this asset. */
    public function usageCount(): int
    {
        return $this->attachments()->count() + $this->categories()->count();
    }
}

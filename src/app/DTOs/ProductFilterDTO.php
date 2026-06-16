<?php
namespace App\DTOs;
final readonly class ProductFilterDTO
{
    public function __construct(
        public ?string $category    = null,
        public ?string $brand       = null,
        public ?string $woodType    = null,
        public ?float  $priceMin    = null,
        public ?float  $priceMax    = null,
        public string  $sort        = '-created_at',
        public ?string $cursor      = null,
        public int     $limit       = 20,
        public ?string $search      = null,
    ) {}

    public static function fromRequest(\Illuminate\Http\Request $r): self
    {
        return new self(
            category: $r->input('filter.category'),
            brand:    $r->input('filter.brand'),
            woodType: $r->input('filter.wood_type'),
            priceMin: $r->input('filter.price_min'),
            priceMax: $r->input('filter.price_max'),
            sort:     $r->input('sort', '-created_at'),
            cursor:   $r->input('cursor'),
            limit:    min((int) $r->input('limit', 20), 100),
            search:   $r->input('filter.search'),
        );
    }
}

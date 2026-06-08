<?php

namespace App\DTOs;

use App\Http\Requests\Product\CreateProductRequest;

final readonly class ProductCreateDTO
{
    public function __construct(
        public int     $categoryId,
        public string  $name,
        public string  $slug,
        public ?string $description,
        public array   $attributes,
        public string  $status = 'active',
    ) {}

    public static function fromRequest(CreateProductRequest $request): self
    {
        return new self(
            categoryId:  $request->validated('category_id'),
            name:        $request->validated('name'),
            slug:        $request->validated('slug'),
            description: $request->validated('description'),
            attributes:  $request->validated('attributes', []),
            status:      $request->validated('status', 'active'),
        );
    }
}

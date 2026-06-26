<?php

namespace App\Services;

use App\DTOs\ProductFilterDTO;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProductService
{
    /**
     * List products with cursor pagination, filtering, and sorting.
     */
    public function list(ProductFilterDTO $dto): CursorPaginator
    {
        Log::info('ProductService: listing products', ['filters' => (array) $dto]);

        $query = Product::active()
            ->with([
                'category',
                'variants' => fn ($q) => $q->active(),
                'media'    => fn ($q) => $q->orderBy('sort_order')->limit(1),
            ]);

        // Filter by category slug
        if ($dto->category) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $dto->category));
        }

        // Filter by brand via JSONB attributes
        if ($dto->brand) {
            $query->whereRaw("attributes @> ?", [json_encode(['brand' => $dto->brand])]);
        }

        // Filter by wood_type via JSONB attributes
        if ($dto->woodType) {
            $query->whereRaw("attributes->>'wood_type' = ?", [$dto->woodType]);
        }

        // Filter by price range (through variants)
        if ($dto->priceMin !== null) {
            $query->whereHas('variants', fn ($q) => $q->active()->where('price', '>=', $dto->priceMin));
        }
        if ($dto->priceMax !== null) {
            $query->whereHas('variants', fn ($q) => $q->active()->where('price', '<=', $dto->priceMax));
        }

        // Full-text search via tsvector.
        // Use websearch_to_tsquery (not to_tsquery): it accepts an arbitrary user
        // string and never throws on special characters (! : & | ( )), so a query
        // like "ghế!" can't produce a 500. It still ANDs terms by default.
        if (! empty(trim((string) $dto->search))) {
            $query->whereRaw(
                "search_vector @@ websearch_to_tsquery('simple', ?)",
                [trim((string) $dto->search)]
            );
        }

        // Sorting: "-created_at" → desc, "created_at" → asc
        $sortField = ltrim($dto->sort, '-');
        $sortDir   = str_starts_with($dto->sort, '-') ? 'desc' : 'asc';
        $allowedSorts = ['created_at', 'name', 'slug'];
        if (in_array($sortField, $allowedSorts, true)) {
            $query->orderBy($sortField, $sortDir);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query->cursorPaginate($dto->limit);
    }

    /**
     * Find a product by its slug with full detail (category, active variants, media).
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function findBySlug(string $slug): Product
    {
        Log::info('ProductService: finding product by slug', ['slug' => $slug]);

        return Product::active()
            ->with([
                'category',
                'variants' => fn ($q) => $q->active(),
                'media',
            ])
            ->where('slug', $slug)
            ->firstOrFail();
    }

    /**
     * Create a new product (admin).
     */
    public function create(array $data): Product
    {
        Log::info('ProductService: creating product', ['name' => $data['name'] ?? 'unknown']);

        return DB::transaction(function () use ($data) {
            $product = Product::create($data);
            Log::info('ProductService: product created', ['id' => $product->id, 'slug' => $product->slug]);

            return $product->load('category');
        });
    }

    /**
     * Update an existing product (admin).
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function update(int $id, array $data): Product
    {
        $product = Product::findOrFail($id);
        $product->update($data);

        Log::info('ProductService: product updated', ['id' => $id]);

        return $product->fresh()->load('category');
    }

    /**
     * Delete (soft-delete) a product (admin).
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function delete(int $id): void
    {
        $product = Product::findOrFail($id);
        $product->delete();

        Log::info('ProductService: product deleted', ['id' => $id]);
    }

    /**
     * Create a variant for a product (admin).
     */
    public function createVariant(int $productId, array $data): ProductVariant
    {
        $product = Product::findOrFail($productId);

        // SKU is optional from the client — auto-generate a unique one from the
        // product slug when not supplied, so admins never have to invent codes.
        if (empty($data['sku'])) {
            $data['sku'] = $this->generateSku($product);
        }

        $variant = $product->variants()->create($data);
        Log::info('ProductService: variant created', ['product_id' => $productId, 'variant_id' => $variant->id]);

        return $variant;
    }

    /**
     * Generate a unique SKU like "GHE-SOFA-DA-01" from the product slug,
     * incrementing the suffix until it doesn't collide with an existing SKU.
     */
    private function generateSku(Product $product): string
    {
        $base = Str::upper(Str::slug($product->slug ?: $product->name));
        $base = $base !== '' ? Str::limit($base, 40, '') : 'SP';
        $sequence = $product->variants()->count() + 1;

        do {
            $sku = sprintf('%s-%02d', $base, $sequence);
            $sequence++;
        } while (ProductVariant::where('sku', $sku)->exists());

        return $sku;
    }

    /**
     * Update a product variant (admin).
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function updateVariant(int $variantId, array $data): ProductVariant
    {
        $variant = ProductVariant::findOrFail($variantId);
        $variant->update($data);

        Log::info('ProductService: variant updated', ['variant_id' => $variantId]);

        return $variant->fresh();
    }
}

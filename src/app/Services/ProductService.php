<?php

namespace App\Services;

use App\DTOs\ProductFilterDTO;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductService
{
    private const SIG_SEP = "\x01";

    /**
     * List products with cursor pagination, filtering, and sorting.
     */
    public function list(ProductFilterDTO $dto): CursorPaginator
    {
        Log::info('ProductService: listing products', ['filters' => (array) $dto]);

        $priceAt = now();
        $effectivePriceSql = 'CAST(CASE WHEN sale_price IS NOT NULL'
            .' AND (sale_starts_at IS NULL OR sale_starts_at <= ?)'
            .' AND (sale_ends_at IS NULL OR sale_ends_at > ?)'
            .' AND (flash_sale_enabled = false OR flash_sale_reserved_quantity < flash_sale_stock)'
            .' THEN sale_price ELSE price END AS DECIMAL(18, 2))';

        $query = Product::active()
            ->with([
                'category',
                'variants' => fn ($q) => $q->active(),
                'media' => fn ($q) => $q->orderBy('sort_order')->limit(1),
            ]);

        // Filter by category slug
        if ($dto->category) {
            $category = Category::query()->where('slug', $dto->category)->first();

            if ($category) {
                $categoryIds = [$category->id];
                $parentIds = [$category->id];

                // Categories are an adjacency list. Walk every level so browsing a
                // parent also includes products assigned to any nested child.
                while ($parentIds !== []) {
                    $parentIds = Category::query()
                        ->whereIn('parent_id', $parentIds)
                        ->pluck('id')
                        ->all();
                    $categoryIds = [...$categoryIds, ...$parentIds];
                }

                $query->whereIn('category_id', $categoryIds);
            } else {
                // Preserve the public listing contract: an unknown category filter
                // returns an empty collection rather than unrelated products.
                $query->whereRaw('1 = 0');
            }
        }

        // Filter by brand via JSONB attributes
        if ($dto->brand) {
            $query->whereRaw('attributes @> ?', [json_encode(['brand' => $dto->brand])]);
        }

        // Filter by wood_type via JSONB attributes
        if ($dto->woodType) {
            $query->whereRaw("attributes->>'wood_type' = ?", [$dto->woodType]);
        }

        // Price filters and sorting use the same server-side effective price.
        // Keeping both bounds in one whereHas also prevents two different
        // variants from independently satisfying min and max.
        if ($dto->priceMin !== null || $dto->priceMax !== null) {
            $query->whereHas('variants', function ($variantQuery) use ($dto, $effectivePriceSql, $priceAt) {
                $variantQuery->active();
                if ($dto->priceMin !== null) {
                    $variantQuery->whereRaw("{$effectivePriceSql} >= ?", [$priceAt, $priceAt, $dto->priceMin]);
                }
                if ($dto->priceMax !== null) {
                    $variantQuery->whereRaw("{$effectivePriceSql} <= ?", [$priceAt, $priceAt, $dto->priceMax]);
                }
            });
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

        // Sorting: "-field" → desc, "field" → asc. Public sort keys map to real,
        // indexable columns so cursor pagination can keyset on them. Scheduled
        // prices need a live aggregate because a sale can begin/end without a
        // database write; the denormalised regular min_price cannot represent it.
        $sortField = ltrim($dto->sort, '-');
        $sortDir = str_starts_with($dto->sort, '-') ? 'desc' : 'asc';
        $sortColumns = [
            'created_at' => 'created_at',
            'name' => 'name',
            'slug' => 'slug',
        ];
        if (in_array($sortField, ['price', 'base_price'], true)) {
            $query->addSelect([
                'effective_min_price' => ProductVariant::query()
                    ->selectRaw("MIN({$effectivePriceSql})", [$priceAt, $priceAt])
                    ->whereColumn('product_variants.product_id', 'products.id')
                    ->where('is_active', true),
            ])->orderBy('effective_min_price', $sortDir);
        } elseif (isset($sortColumns[$sortField])) {
            $query->orderBy($sortColumns[$sortField], $sortDir);
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query->cursorPaginate($dto->limit);
    }

    /**
     * Products ranked by fulfilled sales volume — total units in delivered orders. Returns
     * active products only, most-sold first. Items whose variant has been deleted
     * (order_items.variant_id is null) cannot be attributed to a product and are
     * excluded by the inner join.
     *
     * @return Collection<int, Product>
     */
    public function bestSellers(int $limit = 8): Collection
    {
        $ranking = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
            ->where('orders.status', OrderStatus::Delivered->value)
            ->groupBy('product_variants.product_id')
            ->select('product_variants.product_id', DB::raw('SUM(order_items.quantity) as sold'))
            ->orderByDesc('sold')
            ->limit($limit)
            ->get();

        $orderedIds = $ranking->pluck('product_id')->all();
        if ($orderedIds === []) {
            return new Collection;
        }

        return Product::active()
            ->with([
                'category',
                'variants' => fn ($q) => $q->active(),
                'media' => fn ($q) => $q->orderBy('sort_order')->limit(1),
            ])
            ->whereIn('id', $orderedIds)
            ->get()
            ->sortBy(fn (Product $p) => array_search($p->id, $orderedIds, true))
            ->values();
    }

    /**
     * Active products explicitly curated by staff. Position is deterministic;
     * creation time and id break ties without pretending sales evidence exists.
     *
     * @return Collection<int, Product>
     */
    public function featured(int $limit = 8): Collection
    {
        return Product::active()
            ->where('is_featured', true)
            ->with([
                'category',
                'variants' => fn ($q) => $q->active(),
                'media' => fn ($q) => $q->orderBy('sort_order')->limit(1),
            ])
            ->orderByRaw('CASE WHEN featured_position IS NULL THEN 1 ELSE 0 END')
            ->orderBy('featured_position')
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Find a product by its slug with full detail (category, active variants, media).
     *
     * @throws ModelNotFoundException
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
     * @throws ModelNotFoundException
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
     * @throws ModelNotFoundException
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
    public function createVariant(Product|int $product, array $data): ProductVariant
    {
        $product = $product instanceof Product ? $product : Product::findOrFail($product);
        $options = $product->variant_options ?? [];

        if (! empty($options)) {
            // Sản phẩm có thuộc tính → biến thể BẮT BUỘC gắn với một tổ hợp thuộc tính.
            // Đây là chốt chặn luồng "thêm thủ công" tạo biến thể orphan (attributes rỗng).
            if (empty($data['attributes'])) {
                throw ValidationException::withMessages([
                    'attributes' => 'Vui lòng chọn giá trị cho các thuộc tính của sản phẩm.',
                ]);
            }

            $this->assertAttributesMatchOptions($data['attributes'], $options);
            $this->assertAttributesCoverAllOptions($data['attributes'], $options);
            $data['name'] = $this->deriveVariantName($data['attributes'], $options);
            $data['options_key'] = $this->variantSignature($data['attributes'], $options);

            // Một biến thể / một tổ hợp. Chặn sớm để trả 422 thân thiện; unique index
            // là backstop cho race (hai request gần đồng thời).
            if ($product->variants()->where('options_key', $data['options_key'])->exists()) {
                throw ValidationException::withMessages([
                    'attributes' => 'Tổ hợp thuộc tính này đã có biến thể.',
                ]);
            }
        } else {
            // Sản phẩm đơn giản: biến thể tự do, không khóa tổ hợp (cho phép nhiều biến thể).
            $data['options_key'] = null;
        }

        // SKU is optional from the client — auto-generate a unique one from the
        // product slug when not supplied, so admins never have to invent codes.
        if (empty($data['sku'])) {
            $data['sku'] = $this->generateSku($product);
        }

        $variant = $product->variants()->create($data);
        StockMovement::query()->firstOrCreate(
            [
                'variant_id' => $variant->id,
                'idempotency_key' => "variant:{$variant->id}:opening_balance",
            ],
            [
                'actor_id' => auth()->id(),
                'type' => 'opening_balance',
                'quantity_delta' => $variant->stock_quantity,
                'stock_before' => 0,
                'stock_after' => $variant->stock_quantity,
                'reserved_before' => (int) $variant->reserved_quantity,
                'reserved_after' => (int) $variant->reserved_quantity,
                'reason' => 'variant_created',
            ],
        );
        Log::info('ProductService: variant created', ['product_id' => $product->id, 'variant_id' => $variant->id]);

        return $variant;
    }

    /** Chữ ký tổ hợp: nối label theo đúng thứ tự option. */
    public function variantSignature(array $attributes, array $options): string
    {
        $parts = [];
        foreach ($options as $option) {
            $parts[] = (string) ($attributes[$option['name']] ?? '');
        }

        return implode(self::SIG_SEP, $parts);
    }

    /** Tên biến thể tự suy ra = nối label theo thứ tự option, ngăn bằng " / ". */
    public function deriveVariantName(array $attributes, array $options): string
    {
        $parts = [];
        foreach ($options as $option) {
            if (isset($attributes[$option['name']]) && $attributes[$option['name']] !== '') {
                $parts[] = $attributes[$option['name']];
            }
        }

        return implode(' / ', $parts);
    }

    /** Mọi option phải được chọn — không cho tổ hợp thiếu thuộc tính. */
    public function assertAttributesCoverAllOptions(array $attributes, array $options): void
    {
        foreach ($options as $option) {
            $name = $option['name'];
            if (! array_key_exists($name, $attributes) || $attributes[$name] === '' || $attributes[$name] === null) {
                throw ValidationException::withMessages([
                    'attributes' => "Vui lòng chọn giá trị cho thuộc tính \"{$name}\".",
                ]);
            }
        }
    }

    /** Mỗi key attributes phải là 1 option, value phải nằm trong tập label khai báo. */
    public function assertAttributesMatchOptions(array $attributes, array $options): void
    {
        $allowed = [];
        foreach ($options as $option) {
            $allowed[$option['name']] = array_column($option['values'], 'label');
        }
        foreach ($attributes as $name => $label) {
            if (! array_key_exists($name, $allowed) || ! in_array($label, $allowed[$name], true)) {
                throw ValidationException::withMessages([
                    'attributes' => "Thuộc tính \"{$name}: {$label}\" không khớp tùy chọn sản phẩm.",
                ]);
            }
        }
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
     * Tạo các tổ hợp còn thiếu (idempotent theo signature). Trả về toàn bộ variants của product.
     *
     * @param  array<int,array{attributes:array,price:numeric,stock_quantity:int,sku?:?string}>  $rows
     */
    public function bulkCreateVariants(int $productId, array $rows): \Illuminate\Support\Collection
    {
        $product = Product::findOrFail($productId);
        $options = $product->variant_options ?? [];

        return DB::transaction(function () use ($product, $options, $rows) {
            $existing = $product->variants()->get()
                ->map(fn ($v) => $this->variantSignature($v->attributes ?? [], $options))
                ->all();

            foreach ($rows as $row) {
                $attributes = $row['attributes'] ?? [];
                $sig = $this->variantSignature($attributes, $options);
                if (in_array($sig, $existing, true)) {
                    continue; // đã có → bỏ qua
                }
                $this->createVariant($product, [
                    'attributes' => $attributes,
                    'price' => $row['price'],
                    'stock_quantity' => $row['stock_quantity'],
                    'sku' => $row['sku'] ?? null,
                ]);
                $existing[] = $sig;
            }

            return $product->fresh()->variants;
        });
    }

    /**
     * Update a product variant (admin).
     *
     * @throws ModelNotFoundException
     */
    public function updateVariant(int $variantId, array $data): ProductVariant
    {
        $variant = ProductVariant::findOrFail($variantId);

        // Sửa attributes → phải giữ options_key và tên đồng bộ, và không trùng tổ hợp khác.
        if (array_key_exists('attributes', $data)) {
            $options = $variant->product->variant_options ?? [];

            if (! empty($options) && ! empty($data['attributes'])) {
                $this->assertAttributesMatchOptions($data['attributes'], $options);
                $this->assertAttributesCoverAllOptions($data['attributes'], $options);
                $data['name'] = $this->deriveVariantName($data['attributes'], $options);
                $data['options_key'] = $this->variantSignature($data['attributes'], $options);

                $clashes = ProductVariant::where('product_id', $variant->product_id)
                    ->where('options_key', $data['options_key'])
                    ->where('id', '!=', $variant->id)
                    ->exists();
                if ($clashes) {
                    throw ValidationException::withMessages([
                        'attributes' => 'Tổ hợp thuộc tính này đã có biến thể.',
                    ]);
                }
            }
        }

        $variant->update($data);

        Log::info('ProductService: variant updated', ['variant_id' => $variantId]);

        return $variant->fresh();
    }
}

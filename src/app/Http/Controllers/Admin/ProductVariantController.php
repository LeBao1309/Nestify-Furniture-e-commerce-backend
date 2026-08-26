<?php

namespace App\Http\Controllers\Admin;

use App\Actions\AdjustInventory;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminProductVariantResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Services\ProductService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductVariantController extends Controller
{
    public function __construct(
        private readonly ProductService $service,
        private readonly AdjustInventory $adjustInventory,
    ) {}

    /**
     * POST /api/admin/products/{id}/variants — create a variant.
     */
    public function store(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'sku' => ['nullable', 'string', 'max:100', 'unique:product_variants,sku'],
            'name' => ['nullable', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'decimal:0', 'min:0'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'attributes' => ['nullable', 'array'],
            'sale_price' => ['nullable', 'numeric', 'decimal:0', 'min:0', 'lt:price'],
            'sale_starts_at' => ['nullable', 'date'],
            'sale_ends_at' => ['nullable', 'date', 'after:sale_starts_at'],
            'flash_sale_enabled' => ['sometimes', 'boolean'],
            'flash_sale_stock' => ['nullable', 'integer', 'min:1'],
            'flash_sale_limit_per_order' => ['nullable', 'integer', 'min:1'],
            'model_3d_url' => ['nullable', 'string', 'url', 'max:500'],
        ]);

        // For products WITHOUT variant_options, name must be provided explicitly.
        $product = Product::find($id);
        if ($product && empty($product->variant_options) && empty($data['name'])) {
            throw ValidationException::withMessages([
                'name' => 'Vui lòng nhập tên phiên bản.',
            ]);
        }
        if (($data['flash_sale_enabled'] ?? false)
            && (($data['sale_price'] ?? null) === null || empty($data['sale_starts_at']) || empty($data['sale_ends_at']) || ($data['flash_sale_stock'] ?? null) === null)) {
            throw ValidationException::withMessages([
                'flash_sale_enabled' => 'Flash Sale cần giá sale, thời gian bắt đầu/kết thúc và số lượng phân bổ.',
            ]);
        }

        try {
            $variant = $this->service->createVariant($id, $data);

            return response()->json([
                'data' => new AdminProductVariantResource($variant),
            ], 201);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.'],
            ], 404);
        } catch (UniqueConstraintViolationException) {
            // Backstop cho race: unique(product_id, options_key) đã chặn ở DB.
            throw ValidationException::withMessages([
                'attributes' => 'Tổ hợp thuộc tính này đã có biến thể.',
            ]);
        }
    }

    /**
     * POST /api/admin/products/{id}/variants/bulk — bulk-create missing variant combinations (idempotent).
     */
    public function bulkStore(Request $request, int $productId): JsonResponse
    {
        $data = $request->validate([
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.attributes' => ['required', 'array'],
            'variants.*.price' => ['required', 'numeric', 'decimal:0', 'min:0'],
            'variants.*.stock_quantity' => ['required', 'integer', 'min:0'],
            'variants.*.sku' => ['nullable', 'string', 'max:100'],
        ]);

        $product = Product::find($productId);
        if (! $product) {
            return response()->json(['error' => ['code' => 'NOT_FOUND', 'message' => 'Sản phẩm không tồn tại.']], 404);
        }

        foreach ($data['variants'] as $row) {
            $this->service->assertAttributesMatchOptions($row['attributes'], $product->variant_options ?? []);
        }

        $variants = $this->service->bulkCreateVariants($productId, $data['variants']);

        return response()->json(['data' => AdminProductVariantResource::collection($variants)], 201);
    }

    /**
     * PATCH /api/admin/variants/{id} — update a variant.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'price' => ['sometimes', 'numeric', 'decimal:0', 'min:0'],
            'attributes' => ['nullable', 'array'],
            'sale_price' => ['nullable', 'numeric', 'decimal:0', 'min:0'],
            'sale_starts_at' => ['nullable', 'date'],
            'sale_ends_at' => ['nullable', 'date'],
            'flash_sale_enabled' => ['sometimes', 'boolean'],
            'flash_sale_stock' => ['nullable', 'integer', 'min:1'],
            'flash_sale_limit_per_order' => ['nullable', 'integer', 'min:1'],
            'model_3d_url' => ['nullable', 'string', 'url', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $existing = ProductVariant::findOrFail($id);
        $regularPrice = (string) ($data['price'] ?? $existing->price);
        $salePrice = array_key_exists('sale_price', $data) ? $data['sale_price'] : $existing->sale_price;
        if ($salePrice !== null && bccomp((string) $salePrice, $regularPrice, 2) >= 0) {
            throw ValidationException::withMessages(['sale_price' => 'Giá sale phải thấp hơn giá thường.']);
        }
        $start = array_key_exists('sale_starts_at', $data) ? $data['sale_starts_at'] : $existing->sale_starts_at;
        $end = array_key_exists('sale_ends_at', $data) ? $data['sale_ends_at'] : $existing->sale_ends_at;
        if ($start && $end && Carbon::parse($end)->lessThanOrEqualTo(Carbon::parse($start))) {
            throw ValidationException::withMessages(['sale_ends_at' => 'Thời điểm kết thúc phải sau thời điểm bắt đầu.']);
        }
        $flashEnabled = (bool) ($data['flash_sale_enabled'] ?? $existing->flash_sale_enabled);
        $flashStock = $data['flash_sale_stock'] ?? $existing->flash_sale_stock;
        if ($flashEnabled && ($salePrice === null || ! $start || ! $end || $flashStock === null)) {
            throw ValidationException::withMessages([
                'flash_sale_enabled' => 'Flash Sale cần giá sale, thời gian bắt đầu/kết thúc và số lượng phân bổ.',
            ]);
        }
        if ($flashStock !== null && (int) $flashStock < (int) $existing->flash_sale_reserved_quantity) {
            throw ValidationException::withMessages(['flash_sale_stock' => 'Không thể giảm thấp hơn số lượng Flash Sale đã phân bổ.']);
        }

        try {
            $variant = $this->service->updateVariant($id, $data);

            return response()->json([
                'data' => new AdminProductVariantResource($variant),
            ]);
        } catch (ModelNotFoundException) {
            return response()->json([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Biến thể không tồn tại.'],
            ], 404);
        }
    }

    public function adjustStock(Request $request, ProductVariant $variant): JsonResponse
    {
        $data = $request->validate([
            'operation' => ['required', 'string', 'in:stock_in,stock_out,inventory_gain,inventory_loss'],
            'quantity_delta' => ['required', 'integer', 'not_in:0'],
            'reference' => ['nullable', 'string', 'max:100'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:100'],
        ]);

        $variant = $this->adjustInventory->execute(
            $variant->id,
            (int) $data['quantity_delta'],
            $data['operation'],
            $data['reason'],
            $data['idempotency_key'],
            $data['reference'] ?? null,
        );

        return response()->json(['data' => new AdminProductVariantResource($variant)]);
    }

    public function inventory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'threshold' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'low_stock_only' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $q = trim($data['q'] ?? '');
        $threshold = (int) ($data['threshold'] ?? 5);

        $variants = ProductVariant::query()
            ->with('product:id,name,slug')
            ->when($q !== '', fn (Builder $query) => $query->where(function (Builder $nested) use ($q): void {
                $nested->whereLike('sku', "%{$q}%")
                    ->orWhereLike('name', "%{$q}%")
                    ->orWhereHas('product', fn (Builder $product) => $product->whereLike('name', "%{$q}%"));
            }))
            ->when($request->boolean('low_stock_only'), fn (Builder $query) => $query->whereRaw('(stock_quantity - reserved_quantity) <= ?', [$threshold]))
            ->orderByRaw('(stock_quantity - reserved_quantity) asc')
            // Keep the replenishment queue scannable while retaining enough
            // context for stock staff to work through a useful batch at once.
            ->paginate(12);

        return AdminProductVariantResource::collection($variants)->additional(['threshold' => $threshold])->response();
    }

    public function movements(Request $request, ProductVariant $variant): JsonResponse
    {
        $movements = $this->movementQuery($request, $variant)->paginate(30);

        return response()->json(['data' => $movements]);
    }

    public function exportMovements(Request $request, ProductVariant $variant): StreamedResponse
    {
        $query = $this->movementQuery($request, $variant);

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Thời gian', 'SKU', 'Nghiệp vụ', 'Chứng từ', 'Số lượng', 'Tồn trước', 'Tồn sau', 'Đang giữ trước', 'Đang giữ sau', 'Nhân viên', 'Lý do']);
            foreach ($query->cursor() as $movement) {
                fputcsv($output, [
                    $movement->created_at?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s'),
                    $this->csvText($movement->variant?->sku),
                    $this->csvText($movement->type),
                    $this->csvText($movement->reference),
                    $movement->quantity_delta,
                    $movement->stock_before,
                    $movement->stock_after,
                    $movement->reserved_before,
                    $movement->reserved_after,
                    $this->csvText($movement->actor?->name ?? 'Hệ thống'),
                    $this->csvText($movement->reason),
                ]);
            }
            fclose($output);
        }, "so-kho-{$variant->sku}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function movementQuery(Request $request, ProductVariant $variant): Builder
    {
        $data = $request->validate([
            'type' => ['nullable', 'string', 'in:opening_balance,adjustment,stock_in,stock_out,inventory_gain,inventory_loss,reserve,release,commit,restock'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'reference' => ['nullable', 'string', 'max:100'],
            'actor' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return StockMovement::query()
            ->where('variant_id', $variant->id)
            ->with(['variant:id,sku', 'actor:id,name', 'order:id,order_number'])
            ->when($data['type'] ?? null, fn (Builder $query, string $type) => $query->where('type', $type))
            ->when($data['date_from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '>=', $date))
            ->when($data['date_to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '<=', $date))
            ->when($data['reference'] ?? null, fn (Builder $query, string $reference) => $query->whereLike('reference', "%{$reference}%"))
            ->when($data['actor'] ?? null, fn (Builder $query, string $actor) => $query->whereHas('actor', fn (Builder $user) => $user->whereLike('name', "%{$actor}%")))
            ->latest('id');
    }

    private function csvText(?string $value): ?string
    {
        return $value !== null && preg_match('/^[=+\-@]/', $value) ? "'{$value}" : $value;
    }

    public function lowStock(Request $request): JsonResponse
    {
        $threshold = max(0, min(1000, $request->integer('threshold', 5)));
        $variants = ProductVariant::query()
            ->with('product:id,name,slug')
            ->whereRaw('(stock_quantity - reserved_quantity) <= ?', [$threshold])
            ->orderByRaw('(stock_quantity - reserved_quantity) asc')
            ->paginate(30);

        return AdminProductVariantResource::collection($variants)
            ->additional(['threshold' => $threshold])
            ->response();
    }
}

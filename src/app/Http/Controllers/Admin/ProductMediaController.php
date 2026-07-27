<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\DTOs\MediaUploadDTO;
use App\Exceptions\MediaUploadException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AttachMediaRequest;
use App\Http\Requests\Admin\UploadMediaRequest;
use App\Http\Resources\ProductMediaResource;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use     Illuminate\Validation\ValidationException;

/**
 * Manages media assets for a product (upload, delete, reorder).
 *
 * Design constraints:
 * - NO Cloudinary calls in this class — all calls go through MediaService.
 * - NO business logic — controller responsibilities are:
 *     1. Validate HTTP input (via FormRequest or inline $request->validate()).
 *     2. Build DTOs / pass models to the service.
 *     3. Map service responses / exceptions to HTTP responses.
 */
class ProductMediaController extends Controller
{
    public function __construct(private readonly MediaService $service) {}

    /**
     * POST /api/admin/products/{product}/media
     *
     * Upload a new media file and attach it to the product.
     *
     * @return JsonResponse  201 with the new ProductMediaResource on success.
     *                       503 with MEDIA_UPLOAD_FAILED if Cloudinary is down.
     */
    public function store(UploadMediaRequest $request, Product $product): JsonResponse
    {
        try {
            $media = $this->service->upload(
                MediaUploadDTO::fromRequest($request, $product->id)
            );

            return response()->json([
                'data' => new ProductMediaResource($media),
            ], 201);
        } catch (MediaUploadException $e) {
            // Decision: 503 (not 500) — the failure is an upstream dependency,
            // not an application bug. The client should retry later.
            return response()->json([
                'error' => [
                    'code'    => 'MEDIA_UPLOAD_FAILED',
                    'message' => 'Dịch vụ lưu trữ media tạm thời không khả dụng. Vui lòng thử lại sau.',
                ],
            ], 503);
        }
    }

    /**
     * DELETE /api/admin/products/{product}/media/{media}
     *
     * Remove a media file from Cloudinary and the database.
     *
     * Decision: We explicitly verify that $media->product_id === $product->id
     * rather than relying solely on route model binding. Reason: Laravel's
     * implicit scoping for nested resources uses the parent key name by
     * convention, but an explicit check is a clear, auditable security gate.
     *
     * @return JsonResponse  204 on success, 403 if media belongs to another product.
     */
    public function destroy(Product $product, ProductMedia $media): JsonResponse
    {
        // Ownership check — must belong to this product
        if ($media->product_id !== $product->id) {
            return response()->json([
                'error' => [
                    'code'    => 'FORBIDDEN',
                    'message' => 'Media này không thuộc sản phẩm được chỉ định.',
                ],
            ], 403);
        }

        // Decision: detach() only removes the junction row — the reusable
        // MediaAsset (and its Cloudinary file) survive, since it may be
        // referenced elsewhere (another product, another variant, a category).
        $this->service->detach($media);

        return response()->json(null, 204);
    }

    /**
     * POST /api/admin/products/{product}/media/attach
     *
     * Attach one or more existing Media Library assets to a product, appended
     * after the current max sort_order, optionally tagged to a variant.
     *
     * @return JsonResponse  200 with the product's full refreshed media list.
     */
    public function attach(AttachMediaRequest $request, Product $product): JsonResponse
    {
        $variantId = $request->validated('variant_id');

        $this->service->attachToProduct(
            $product,
            $request->validated('media_asset_ids'),
            $variantId !== null ? (int) $variantId : null,
        );

        $media = $product->media()->orderBy('sort_order')->get();

        return response()->json([
            'data' => ProductMediaResource::collection($media),
        ]);
    }

    /**
     * PATCH /api/admin/products/{product}/media/{media}
     *
     * Re-tag a media item to a variant (or back to agnostic). `variant_id` must
     * be present in the body (nullable): null = agnostic, or a variant of THIS
     * product. A variant from another product → 422.
     *
     * @return JsonResponse  200 with the updated resource, 403 if media belongs
     *                       to another product, 422 on invalid variant_id.
     */
    public function update(Request $request, Product $product, ProductMedia $media): JsonResponse
    {
        // Ownership check — mirror destroy(): explicit, auditable gate.
        if ($media->product_id !== $product->id) {
            return response()->json([
                'error' => [
                    'code'    => 'FORBIDDEN',
                    'message' => 'Media này không thuộc sản phẩm được chỉ định.',
                ],
            ], 403);
        }

        $data = $request->validate([
            'variant_id' => [
                'sometimes',
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')->where('product_id', $product->id),
            ],
            'is_thumbnail' => ['sometimes', 'boolean'],
        ], [
            'variant_id.exists'  => 'Phiên bản không thuộc sản phẩm này.',
        ]);

        if (! array_key_exists('variant_id', $data) && ! array_key_exists('is_thumbnail', $data)) {
            throw ValidationException::withMessages([
                'media' => 'Cần gửi phạm vi ảnh hoặc trạng thái ảnh đại diện.',
            ]);
        }

        DB::transaction(function () use ($data, $media, $product): void {
            if (($data['is_thumbnail'] ?? false) === true) {
                $product->media()->lockForUpdate()->get();
                $product->media()->where('id', '!=', $media->id)->update(['is_thumbnail' => false]);
            }

            $updates = [];
            if (array_key_exists('variant_id', $data)) {
                $updates['variant_id'] = $data['variant_id'];
            }
            if (array_key_exists('is_thumbnail', $data)) {
                $updates['is_thumbnail'] = $data['is_thumbnail'];
            }
            $media->update($updates);
        });

        return response()->json([
            'data' => new ProductMediaResource($media->fresh()),
        ]);
    }

    /**
     * PATCH /api/admin/products/{product}/media/reorder
     *
     * Update the display order of all media items for a product.
     *
     * @return JsonResponse  200 with updated media list, or 422 if IDs are invalid.
     */
    public function reorder(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate([
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        try {
            $this->service->reorder($product, $data['ids']);
        } catch (ValidationException $e) {
            return response()->json([
                'error' => [
                    'code'    => 'INVALID_MEDIA_IDS',
                    'message' => $e->getMessage(),
                ],
            ], 422);
        }

        // Return the refreshed ordered list so the client can update its state.
        $media = $product->media()->orderBy('sort_order')->get();

        return response()->json([
            'data' => ProductMediaResource::collection($media),
        ]);
    }
}

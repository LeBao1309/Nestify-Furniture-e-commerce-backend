<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\MediaUploadDTO;
use App\Enums\MediaType;
use App\Exceptions\MediaInUseException;
use App\Exceptions\MediaUploadException;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductMedia;
use Cloudinary\Cloudinary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Handles all Cloudinary media lifecycle operations for products.
 *
 * Decision: This service is the ONLY place in the codebase that calls Cloudinary.
 * Controllers must never inject Cloudinary directly — all interactions go through
 * this service to keep the external dependency centralised and testable.
 *
 * Decision: We inject `Cloudinary` (SDK v2 client) via the constructor so that
 * tests can swap it with a mock. The SDK is auto-bound by the Cloudinary Laravel
 * package's service provider.
 */
// Not `final`: consumers mock this service in tests (e.g. AdminUploadTest). The
// "only place that calls Cloudinary" rule below is a convention, not enforced by
// the keyword.
class MediaService
{
    public function __construct(private readonly Cloudinary $cloudinary) {}

    /**
     * Upload a file to the media library and attach it to a product in one step.
     *
     * Decision: since `product_media` became a junction (Media Library refactor),
     * upload() now delegates to uploadToLibrary() to create the reusable
     * MediaAsset, then persists a ProductMedia attachment row pointing at it. The
     * asset holds url/type/cloudinary_id; the attachment holds product/variant/order.
     *
     * @throws MediaUploadException when the Cloudinary API call fails.
     */
    public function upload(MediaUploadDTO $dto): ProductMedia
    {
        $asset = $this->uploadToLibrary($dto->file, $dto->type, null);

        return DB::transaction(function () use ($dto, $asset) {
            $nextOrder = ProductMedia::where('product_id', $dto->productId)->max('sort_order') ?? -1;

            return ProductMedia::create([
                'product_id'     => $dto->productId,
                'media_asset_id' => $asset->id,
                'variant_id'     => $dto->variantId,
                'sort_order'     => $nextOrder + 1,
            ])->load('asset');
        });
    }

    /**
     * Map an upload "kind" to Cloudinary resource_type + transformation options.
     *
     * Decision: a single kind→options map keeps per-asset rules in one place, so
     * adding a new kind (e.g. 3D models) is a one-line change here plus a matching
     * validation rule in the upload FormRequest — no branching scattered around.
     *
     * @return array{resource_type: string, transformation: array}
     */
    private function optionsForKind(string $kind): array
    {
        return match ($kind) {
            'image' => [
                'resource_type'  => 'image',
                // quality:auto + fetch_format:auto → Cloudinary serves an optimised
                // WebP/AVIF to each client regardless of the bytes uploaded.
                'transformation' => [['quality' => 'auto', 'fetch_format' => 'auto']],
            ],
            'video' => [
                'resource_type'  => 'video',
                'transformation' => [['quality' => 'auto']],
            ],
            // 3D models (.glb/.gltf/.usdz) are stored verbatim — Cloudinary does not
            // transcode them, so they go up as `raw` with no transformation.
            'model' => [
                'resource_type'  => 'raw',
                'transformation' => [],
            ],
            default => throw new \InvalidArgumentException("Unsupported upload kind: {$kind}"),
        };
    }

    /**
     * Upload a file to Cloudinary WITHOUT persisting any DB record, and return the
     * resulting URL + public_id.
     *
     * Used for single-asset fields that live on their owning row (e.g. a category's
     * image_url/image_public_id) rather than in the `product_media` gallery table.
     * The caller is responsible for storing the returned public_id and for deleting
     * the old asset via {@see destroyRaw()} when the field is replaced.
     *
     * @return array{url: string, public_id: string}
     *
     * @throws MediaUploadException when the Cloudinary API call fails.
     */
    public function uploadRaw(\Illuminate\Http\UploadedFile $file, string $kind): array
    {
        $opts = $this->optionsForKind($kind);

        try {
            $result = $this->cloudinary->uploadApi()->upload($file->getRealPath(), [
                'folder'         => config('cloudinary.folder'),
                'resource_type'  => $opts['resource_type'],
                'transformation' => $opts['transformation'],
            ]);
        } catch (\Throwable $e) {
            Log::error('MediaService: Cloudinary raw upload failed', [
                'kind'  => $kind,
                'error' => $e->getMessage(),
            ]);

            throw new MediaUploadException($e->getMessage());
        }

        return [
            'url'       => $result['secure_url'],
            'public_id' => $result['public_id'],
        ];
    }

    /**
     * Delete a single Cloudinary asset by public_id (no DB record involved).
     *
     * Decision: mirrors {@see delete()} — failures are logged as warnings, not
     * thrown, so that replacing/clearing a field is never blocked by an already
     * orphaned or missing asset. The scheduled cleanup job is the safety net.
     */
    public function destroyRaw(string $publicId, string $resourceType = 'image'): void
    {
        try {
            $this->cloudinary->uploadApi()->destroy($publicId, ['resource_type' => $resourceType]);
            Log::info('MediaService: raw asset deleted', ['public_id' => $publicId]);
        } catch (\Throwable $e) {
            Log::warning('MediaService: raw asset delete failed — may be orphaned', [
                'public_id' => $publicId,
                'error'     => $e->getMessage(),
            ]);
        }
    }

    /**
     * Reorder media items for a product.
     *
     * @param  int[]  $orderedIds  Media IDs in the desired display order.
     *
     * @throws \Illuminate\Validation\ValidationException  when an ID does not
     *         belong to $product (prevents reordering another product's media).
     */
    public function reorder(Product $product, array $orderedIds): void
    {
        // ── Validate all IDs belong to this product ─────────────────────────
        $ownedIds = $product->media()->pluck('id')->all();

        $foreignIds = array_diff($orderedIds, $ownedIds);
        if (! empty($foreignIds)) {
            throw ValidationException::withMessages([
                'ids' => 'Một hoặc nhiều ID media không thuộc sản phẩm này.',
            ]);
        }

        // ── Update sort_order in a single transaction ────────────────────────
        DB::transaction(function () use ($orderedIds) {
            foreach ($orderedIds as $position => $mediaId) {
                ProductMedia::where('id', $mediaId)
                    ->update(['sort_order' => $position]);
            }
        });

        Log::info('MediaService: media reordered', [
            'product_id' => $product->id,
            'count'      => count($orderedIds),
        ]);
    }

    /**
     * Upload a file to Cloudinary and persist a reusable library asset (no attachment).
     *
     * Decision: mirrors upload()'s transformation rules, but returns a bare
     * MediaAsset — the caller decides separately whether/where to attach it
     * (see attachToProduct()). This is what makes the asset "reusable".
     *
     * @throws MediaUploadException when the Cloudinary API call fails.
     */
    public function uploadToLibrary(\Illuminate\Http\UploadedFile $file, MediaType $type, ?string $alt = null): MediaAsset
    {
        $opts = $type === MediaType::Image
            ? ['transformation' => [['quality' => 'auto', 'fetch_format' => 'auto']]]
            : ['transformation' => [['quality' => 'auto']]];

        try {
            $result = $this->cloudinary->uploadApi()->upload($file->getRealPath(), array_merge([
                'folder'        => config('cloudinary.folder'),
                'resource_type' => 'auto',
            ], $opts));
        } catch (\Throwable $e) {
            Log::error('MediaService: library upload failed', ['type' => $type->value, 'error' => $e->getMessage()]);
            throw new MediaUploadException($e->getMessage());
        }

        return MediaAsset::create([
            'cloudinary_id'     => $result['public_id'],
            'url'               => $result['secure_url'],
            'type'              => $type->value,
            'alt_text'          => $alt,
            'width'             => $result['width'] ?? null,
            'height'            => $result['height'] ?? null,
            'bytes'             => $result['bytes'] ?? null,
            'original_filename' => $result['original_filename'] ?? $file->getClientOriginalName(),
        ]);
    }

    /**
     * Attach existing library assets to a product, appended after current max sort_order.
     */
    public function attachToProduct(Product $product, array $assetIds, ?int $variantId = null): void
    {
        DB::transaction(function () use ($product, $assetIds, $variantId) {
            $next = ProductMedia::where('product_id', $product->id)->max('sort_order') ?? -1;
            foreach ($assetIds as $assetId) {
                ProductMedia::create([
                    'product_id'     => $product->id,
                    'media_asset_id' => (int) $assetId,
                    'variant_id'     => $variantId,
                    'sort_order'     => ++$next,
                ]);
            }
        });
    }

    /**
     * Detach: remove the attachment row only. Cloudinary + asset untouched.
     */
    public function detach(ProductMedia $attachment): void
    {
        $attachment->delete();
    }

    /** Number of places (product attachments + categories) referencing this asset. */
    public function usageCount(MediaAsset $asset): int
    {
        return $asset->usageCount();
    }

    /**
     * Hard-delete an asset: only when unused. Destroys the Cloudinary asset.
     *
     * @throws MediaInUseException when the asset is still referenced by at
     *         least one product attachment or category.
     */
    public function deleteAsset(MediaAsset $asset): void
    {
        $count = $asset->usageCount();
        if ($count > 0) {
            throw new MediaInUseException($count);
        }

        try {
            $this->cloudinary->uploadApi()->destroy($asset->cloudinary_id, ['resource_type' => 'auto']);
        } catch (\Throwable $e) {
            Log::warning('MediaService: asset Cloudinary delete failed — may be orphaned', [
                'cloudinary_id' => $asset->cloudinary_id, 'error' => $e->getMessage(),
            ]);
        }

        $asset->delete();
    }
}

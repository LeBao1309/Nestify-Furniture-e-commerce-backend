<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\MediaUploadDTO;
use App\Enums\MediaType;
use App\Exceptions\MediaUploadException;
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
final class MediaService
{
    public function __construct(private readonly Cloudinary $cloudinary) {}

    /**
     * Upload a file to Cloudinary and persist the record in `product_media`.
     *
     * Decision: We do NOT delete the Cloudinary asset if the DB insert fails.
     * Rationale: a DB transaction failure could be transient, and deleting the
     * asset immediately risks a race condition with concurrent retries. Orphaned
     * assets are handled by a scheduled cleanup job (out of scope here).
     *
     * @throws MediaUploadException when the Cloudinary API call fails.
     */
    public function upload(MediaUploadDTO $dto): ProductMedia
    {
        // ── 1. Build upload options ─────────────────────────────────────────
        $folder = config('cloudinary.folder');

        $uploadOptions = [
            'folder'        => $folder,
            'resource_type' => 'auto', // Cloudinary auto-detects image vs video
        ];

        if ($dto->type === MediaType::Image) {
            // Decision: quality:auto + fetch_format:auto reduce payload size
            // without manual format negotiation per device/browser.
            $uploadOptions['transformation'] = [
                ['quality' => 'auto', 'fetch_format' => 'auto'],
            ];
        } else {
            // Video: quality:auto only — format negotiation left to the player.
            $uploadOptions['transformation'] = [
                ['quality' => 'auto'],
            ];
        }

        // ── 2. Call Cloudinary ──────────────────────────────────────────────
        try {
            $result = $this->cloudinary
                ->uploadApi()
                ->upload($dto->file->getRealPath(), $uploadOptions);
        } catch (\Throwable $e) {
            // Decision: do NOT log the original filename (PII) — log only the
            // Cloudinary error message and product context.
            Log::error('MediaService: Cloudinary upload failed', [
                'product_id' => $dto->productId,
                'type'       => $dto->type->value,
                'error'      => $e->getMessage(),
            ]);

            throw new MediaUploadException($e->getMessage());
        }

        // ── 3. Persist in DB (inside transaction) ───────────────────────────
        return DB::transaction(function () use ($dto, $result) {
            $nextOrder = ProductMedia::where('product_id', $dto->productId)->max('sort_order') ?? -1;

            return ProductMedia::create([
                'product_id'    => $dto->productId,
                'cloudinary_id' => $result['public_id'],
                'url'           => $result['secure_url'],
                'type'          => $dto->type->value,
                'sort_order'    => $nextOrder + 1,
            ]);
        });
    }

    /**
     * Delete a media record from Cloudinary and from the database.
     *
     * Decision: if Cloudinary deletion fails, we log a warning but still delete
     * the DB record. Rationale: the asset may already be gone (Cloudinary-side
     * cleanup, manual deletion), and keeping a stale DB record is worse than
     * having an orphaned Cloudinary asset (which the cron cleanup handles).
     */
    public function delete(ProductMedia $media): void
    {
        // ── 1. Try to delete from Cloudinary ────────────────────────────────
        try {
            $this->cloudinary
                ->uploadApi()
                ->destroy($media->cloudinary_id, ['resource_type' => 'auto']);
        } catch (\Throwable $e) {
            // Decision: warning (not error) — asset is orphaned but not blocking.
            Log::warning('MediaService: Cloudinary delete failed — asset may be orphaned', [
                'cloudinary_id' => $media->cloudinary_id,
                'media_id'      => $media->id,
                'error'         => $e->getMessage(),
            ]);
            // Intentionally fall through: DB record is deleted regardless.
        }

        // ── 2. Always delete the DB record ──────────────────────────────────
        $media->delete();

        Log::info('MediaService: media deleted', ['media_id' => $media->id]);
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
}

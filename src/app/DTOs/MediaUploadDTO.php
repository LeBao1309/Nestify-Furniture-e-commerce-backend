<?php

declare(strict_types=1);

namespace App\DTOs;

use App\Enums\MediaType;
use App\Http\Requests\Admin\UploadMediaRequest;
use Illuminate\Http\UploadedFile;

/**
 * Carries the validated data needed to upload one media file for a product.
 *
 * Decision: UploadedFile is kept inside the DTO (not just a path) so that
 * MediaService can stream the file directly to Cloudinary without touching
 * the local filesystem unnecessarily. The DTO is final + readonly to prevent
 * accidental mutation inside the service.
 */
final readonly class MediaUploadDTO
{
    public function __construct(
        public int          $productId,
        public UploadedFile $file,
        public MediaType    $type,
        public ?int         $variantId = null, // null = agnostic (all variants)
    ) {}

    /**
     * Factory: build from a validated UploadMediaRequest + resolved product ID.
     *
     * Decision: productId comes from the route parameter (Product model binding),
     * NOT from the request body, to prevent mass-assignment of a foreign key.
     */
    public static function fromRequest(UploadMediaRequest $request, int $productId): self
    {
        $variantId = $request->validated('variant_id');

        return new self(
            productId: $productId,
            file:      $request->validated('file'),
            type:      MediaType::from($request->validated('type')),
            variantId: $variantId !== null ? (int) $variantId : null,
        );
    }
}

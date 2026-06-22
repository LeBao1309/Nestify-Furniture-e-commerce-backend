<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\MediaUploadException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadAssetRequest;
use App\Services\MediaService;
use Illuminate\Http\JsonResponse;

/**
 * Generic, kind-driven asset uploader.
 *
 * POST /api/admin/uploads — uploads a file to Cloudinary and returns its
 * { url, public_id } WITHOUT persisting any DB record. The caller stores the
 * returned values on its own row (e.g. a category's image_url/image_public_id).
 *
 * Design constraints (same as ProductMediaController):
 * - NO Cloudinary calls here — everything goes through MediaService.
 * - NO business logic — validate, delegate, map response/exception to HTTP.
 */
class UploadController extends Controller
{
    public function __construct(private readonly MediaService $service) {}

    public function store(UploadAssetRequest $request): JsonResponse
    {
        try {
            $result = $this->service->uploadRaw(
                $request->file('file'),
                $request->input('kind'),
            );

            return response()->json(['data' => $result], 201);
        } catch (MediaUploadException $e) {
            // 503 (not 500): an upstream dependency is down, not an app bug.
            return response()->json([
                'error' => [
                    'code'    => 'MEDIA_UPLOAD_FAILED',
                    'message' => 'Dịch vụ lưu trữ media tạm thời không khả dụng. Vui lòng thử lại sau.',
                ],
            ], 503);
        }
    }
}

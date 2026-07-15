<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadAssetRequest;
use App\Services\MediaService;
use App\Services\R2ModelSpikeService;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use RuntimeException;

/**
 * Generic, kind-driven asset uploader.
 *
 * POST /api/admin/uploads — uploads images/video to Cloudinary and GLB models
 * to R2, without persisting a DB record. The caller stores the returned URL.
 *
 * Design constraints (same as ProductMediaController):
 * - NO Cloudinary calls here — everything goes through MediaService.
 * - NO business logic — validate, delegate, map response/exception to HTTP.
 */
class UploadController extends Controller
{
    public function __construct(
        private readonly MediaService $service,
        private readonly R2ModelSpikeService $models,
    ) {}

    public function store(UploadAssetRequest $request): JsonResponse
    {
        try {
            if ($request->input('kind') === 'model') {
                $path = $request->file('file')->getRealPath();
                if ($path === false) {
                    throw new RuntimeException('Uploaded GLB has no readable temporary path.');
                }

                return response()->json(['data' => $this->models->upload($path)], 201);
            }

            $result = $this->service->uploadRaw(
                $request->file('file'),
                $request->input('kind'),
            );

            return response()->json(['data' => $result], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'error' => [
                    'code' => 'INVALID_GLB',
                    'message' => 'Tệp GLB không hợp lệ.',
                ],
            ], 422);
        } catch (RuntimeException $e) {
            // 503 (not 500): an upstream dependency is down, not an app bug.
            $model = $request->input('kind') === 'model';
            return response()->json([
                'error' => [
                    'code'    => $model ? 'MODEL_UPLOAD_FAILED' : 'MEDIA_UPLOAD_FAILED',
                    'message' => $model
                        ? 'Dịch vụ lưu trữ mô hình tạm thời không khả dụng. Vui lòng thử lại sau.'
                        : 'Dịch vụ lưu trữ media tạm thời không khả dụng. Vui lòng thử lại sau.',
                ],
            ], 503);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Exceptions\ModelProcessingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmVariantModelRequest;
use App\Http\Requests\Admin\MeasureVariantModelRequest;
use App\Http\Resources\AdminProductVariantResource;
use App\Models\ProductVariant;
use App\Services\VariantModelWorkflow;
use Illuminate\Http\JsonResponse;
use Throwable;

class VariantModelController extends Controller
{
    public function __construct(private readonly VariantModelWorkflow $workflow) {}

    public function presign(ProductVariant $variant): JsonResponse
    {
        try {
            return response()->json(['data' => $this->workflow->presign($variant)]);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => [
                'code' => 'MODEL_PRESIGN_FAILED',
                'message' => 'Không thể chuẩn bị phiên tải mô hình. Vui lòng thử lại.',
            ]], 503);
        }
    }

    public function measure(MeasureVariantModelRequest $request, ProductVariant $variant): JsonResponse
    {
        try {
            $bounds = $this->workflow->measure($variant, $request->validated('staging_token'));

            return response()->json(['data' => ['bounds' => $bounds]]);
        } catch (ModelProcessingException|\InvalidArgumentException $e) {
            return response()->json(['error' => [
                'code' => 'INVALID_GLB',
                'message' => 'Tệp GLB không có mesh hoặc bounding box hợp lệ.',
            ]], 422);
        }
    }

    public function confirm(ConfirmVariantModelRequest $request, ProductVariant $variant): JsonResponse
    {
        $data = $request->validated();
        $result = $this->workflow->confirm(
            $variant,
            $data['staging_token'],
            $data['axis_map'],
            $data['reference_dimension'],
            (float) $data['reference_value_cm'],
            (bool) $data['confirmed'],
        );

        if (isset($result['variant'])) {
            $result['variant'] = new AdminProductVariantResource($result['variant']);
        }

        return response()->json(['data' => $result]);
    }
}

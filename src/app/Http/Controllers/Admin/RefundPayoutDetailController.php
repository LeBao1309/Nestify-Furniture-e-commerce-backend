<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\RefundResource;
use App\Models\Refund;
use App\Services\RefundPayoutDetailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RefundPayoutDetailController extends Controller
{
    public function __construct(private readonly RefundPayoutDetailService $service) {}

    public function verify(Request $request, int $refund): JsonResponse
    {
        $model = Refund::findOrFail($refund);
        $this->service->verify($model, $request->user());

        return response()->json(['data' => new RefundResource($model->fresh()->load('payoutDetail.verifier:id,name'))]);
    }

    public function requestCorrection(Request $request, int $refund): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']]);
        $model = Refund::findOrFail($refund);
        $this->service->requestCorrection($model, $request->user(), $data['reason']);

        return response()->json(['data' => new RefundResource($model->fresh()->load('payoutDetail.verifier:id,name'))]);
    }
}

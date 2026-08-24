<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\RefundPayoutDetailResource;
use App\Models\Refund;
use App\Services\RefundPayoutDetailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RefundPayoutDetailController extends Controller
{
    public function __construct(private readonly RefundPayoutDetailService $service) {}

    public function store(Request $request, int $refund): JsonResponse
    {
        $data = $request->validate([
            'bank_name' => ['required', 'string', 'min:2', 'max:120'],
            'account_holder_name' => ['required', 'string', 'min:2', 'max:150'],
            'account_number' => ['required', 'string', 'regex:/^[0-9]{6,20}$/'],
        ]);

        $detail = $this->service->submit(Refund::findOrFail($refund), $request->user(), $data);

        return response()->json(['data' => new RefundPayoutDetailResource($detail)]);
    }
}

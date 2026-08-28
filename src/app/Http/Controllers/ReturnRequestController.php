<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\ReturnReasonCategory;
use App\Enums\ReturnRequestStatus;
use App\Http\Resources\ReturnRequestResource;
use App\Models\Order;
use App\Models\ReturnRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReturnRequestController extends Controller
{
    public function store(Request $request, int $id): JsonResponse
    {
        abort_if($request->user()->isStaff(), 403, 'Tài khoản nhân viên không thể tạo yêu cầu đổi trả.');
        $validated = $request->validate([
            'reason_category' => ['required', Rule::enum(ReturnReasonCategory::class)],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $returnRequest = DB::transaction(function () use ($request, $id, $validated): ReturnRequest {
            $order = Order::query()->whereKey($id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($order->status === OrderStatus::Delivered, 409, 'Chỉ đơn đã giao mới có thể yêu cầu đổi trả.');
            abort_if(! $order->delivered_at || $order->delivered_at->lt(now()->subDays(7)), 409, 'Đơn đã quá thời hạn yêu cầu đổi trả 7 ngày.');

            return ReturnRequest::firstOrCreate(
                ['order_id' => $order->id],
                ['user_id' => $request->user()->id, 'status' => ReturnRequestStatus::Requested, 'reason_category' => $validated['reason_category'], 'reason' => $validated['reason']],
            );
        });

        return response()->json(['data' => new ReturnRequestResource($returnRequest)], $returnRequest->wasRecentlyCreated ? 201 : 200);
    }

    public function ship(Request $request, int $id): JsonResponse
    {
        abort_if($request->user()->isStaff(), 403, 'Tài khoản nhân viên không thể gửi hàng đổi trả.');
        $validated = $request->validate([
            'return_carrier' => ['required', 'string', 'max:255'],
            'return_tracking_number' => ['nullable', 'string', 'max:255'],
        ]);

        $item = DB::transaction(function () use ($request, $id, $validated): ReturnRequest {
            $item = ReturnRequest::query()->whereKey($id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $trackingNumber = trim((string) ($validated['return_tracking_number'] ?? ''));
            $carrier = trim($validated['return_carrier']);

            if ($item->status === ReturnRequestStatus::InTransit
                && $trackingNumber !== ''
                && $item->return_carrier === $carrier
                && $item->return_tracking_number === $trackingNumber) {
                return $item;
            }

            abort_unless($item->status === ReturnRequestStatus::Approved, 409, 'Yêu cầu chưa được duyệt hoặc hàng đã được gửi.');
            if ($trackingNumber === '') {
                $item->update([
                    'return_carrier' => $carrier,
                    'return_tracking_number' => null,
                ]);

                return $item;
            }

            $item->update([
                'return_carrier' => $carrier,
                'return_tracking_number' => $trackingNumber,
                'status' => ReturnRequestStatus::InTransit,
                'shipped_at' => now(),
            ]);

            return $item;
        });

        return response()->json(['data' => new ReturnRequestResource($item)]);
    }
}

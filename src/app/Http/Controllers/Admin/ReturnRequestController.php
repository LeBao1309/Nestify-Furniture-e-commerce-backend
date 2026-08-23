<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\RestockInventory;
use App\Enums\ReturnRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ReturnRequestResource;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\ReturnRequest;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReturnRequestController extends Controller
{
    public function __construct(
        private readonly RestockInventory $restockInventory,
        private readonly PaymentService $paymentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $status = $request->validate(['status' => ['nullable', Rule::enum(ReturnRequestStatus::class)]])['status'] ?? null;
        $requests = ReturnRequest::query()->with(['order:id,order_number,total', 'user:id,name,email'])
            ->when($status, fn ($query) => $query->where('status', $status))->latest()->paginate(20);

        return response()->json(['data' => $requests->map(fn (ReturnRequest $item) => [
            ...(new ReturnRequestResource($item))->resolve(),
            'order' => $item->order,
            'customer' => $item->user,
        ]), 'meta' => ['total' => $requests->total(), 'last_page' => $requests->lastPage()]]);
    }

    public function review(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([ReturnRequestStatus::Approved->value, ReturnRequestStatus::Rejected->value])],
            'resolution_note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $item = DB::transaction(function () use ($request, $id, $validated): ReturnRequest {
            $item = ReturnRequest::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($item->status === ReturnRequestStatus::Requested, 409, 'Yêu cầu này đã được xử lý.');
            $oldStatus = $item->status->value;
            $item->update([
                'status' => $validated['status'],
                'resolution_note' => $validated['resolution_note'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'return_request.review',
                'entity_type' => 'return_request',
                'entity_id' => $item->id,
                'old_values' => ['status' => $oldStatus],
                'new_values' => ['status' => $validated['status'], 'resolution_note' => $validated['resolution_note']],
            ]);

            return $item;
        });

        return response()->json(['data' => new ReturnRequestResource($item)]);
    }

    public function receive(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'inspection_note' => ['required', 'string', 'min:5', 'max:1000'],
            'restock' => ['required', 'boolean'],
        ]);

        $item = DB::transaction(function () use ($request, $id, $validated): ReturnRequest {
            $item = ReturnRequest::query()->with('order.items')->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($item->status === ReturnRequestStatus::InTransit, 409, 'Chỉ xác nhận yêu cầu có hàng đang gửi về.');

            if ($validated['restock']) {
                foreach ($item->order->items as $orderItem) {
                    if ($orderItem->variant_id) {
                        $this->restockInventory->execute(
                            $orderItem->variant_id,
                            $orderItem->quantity,
                            "return:{$item->id}:restock:{$orderItem->variant_id}",
                            $item->order_id,
                            'customer_return_received',
                        );
                    }
                }
            }

            $item->update([
                'status' => ReturnRequestStatus::Received,
                'inspection_note' => $validated['inspection_note'],
                'received_at' => now(),
                'restocked_at' => $validated['restock'] ? now() : null,
            ]);
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'return_request.receive',
                'entity_type' => 'return_request',
                'entity_id' => $item->id,
                'old_values' => ['status' => ReturnRequestStatus::InTransit->value],
                'new_values' => ['status' => ReturnRequestStatus::Received->value, 'restocked' => $validated['restock'], 'inspection_note' => $validated['inspection_note']],
            ]);

            return $item;
        });

        return response()->json(['data' => new ReturnRequestResource($item)]);
    }

    public function recordRefund(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $item = DB::transaction(function () use ($request, $id, $validated): ReturnRequest {
            $item = ReturnRequest::query()->with('order')->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($item->status === ReturnRequestStatus::Received, 409, 'Chỉ ghi hoàn tiền sau khi đã nhận và kiểm tra hàng.');

            if ((float) $item->order->total <= 0) {
                $item->update(['status' => ReturnRequestStatus::Completed, 'completed_at' => now()]);

                return $item;
            }

            $payment = Payment::query()->where('order_id', $item->order_id)->latest('id')->first();
            abort_unless($payment, 409, 'Không tìm thấy thanh toán để hoàn.');
            $remaining = (float) $payment->amount - (float) $payment->refunded_amount;
            abort_if($remaining <= 0, 409, 'Thanh toán đã được hoàn đủ trước đó.');
            $refundedPayment = $this->paymentService->refund($item->order, $remaining, $validated['reason'] ?? 'Hoàn tiền đổi trả');
            $item->update([
                'status' => ReturnRequestStatus::RefundPending,
                'refund_amount' => $remaining,
                'refund_recorded_at' => now(),
            ]);
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'return_request.refund_recorded',
                'entity_type' => 'return_request',
                'entity_id' => $item->id,
                'old_values' => ['status' => ReturnRequestStatus::Received->value],
                'new_values' => ['status' => ReturnRequestStatus::RefundPending->value, 'refund_amount' => (float) $refundedPayment->refunded_amount],
            ]);

            return $item;
        });

        return response()->json(['data' => new ReturnRequestResource($item)]);
    }

    public function complete(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $item = DB::transaction(function () use ($id, $validated): ReturnRequest {
            $item = ReturnRequest::query()->with('order')->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($item->status === ReturnRequestStatus::RefundPending, 409, 'Khoản hoàn chưa được ghi nhận hoặc return đã hoàn tất.');
            $this->paymentService->completeManualRefund($item->order, $validated['reference'], $validated['note'] ?? null);
            $item->update([
                'status' => ReturnRequestStatus::Completed,
                'refund_reference' => $validated['reference'],
                'completed_at' => now(),
            ]);

            return $item;
        });

        return response()->json(['data' => new ReturnRequestResource($item)]);
    }
}

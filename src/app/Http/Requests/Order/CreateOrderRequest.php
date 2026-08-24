<?php

declare(strict_types=1);

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

class CreateOrderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $key = $this->header('Idempotency-Key');

        // The header is the only source of truth. Do not accept a body field that
        // could disagree with what intermediaries and clients use for replay.
        $this->merge([
            'idempotency_key' => is_string($key) ? trim($key) : null,
        ]);
    }

    public function authorize(): bool
    {
        // Auth is handled by 'auth:sanctum' middleware.
        // Any authenticated + verified user can place an order.
        return true;
    }

    public function rules(): array
    {
        return [
            'address_id' => ['required', 'integer', 'exists:addresses,id'],
            'voucher_code' => ['nullable', 'string', 'max:50'],
            'source' => ['required', 'in:cart,scene'],
            'scene_id' => ['required_if:source,scene', 'nullable', 'integer', 'exists:room_scenes,id'],
            'notes' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['nullable', 'in:payos,cod'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:128'],
        ];
    }

    public function messages(): array
    {
        return [
            'address_id.required' => 'Vui lòng chọn địa chỉ giao hàng.',
            'address_id.exists' => 'Địa chỉ không tồn tại.',
            'source.required' => 'Vui lòng chọn nguồn đặt hàng.',
            'source.in' => 'Nguồn đặt hàng không hợp lệ.',
            'scene_id.required_if' => 'Vui lòng chọn phòng thiết kế khi đặt từ 3D planner.',
            'scene_id.exists' => 'Phòng thiết kế không tồn tại.',
            'voucher_code.max' => 'Mã giảm giá không được quá 50 ký tự.',
            'notes.max' => 'Ghi chú không được quá 500 ký tự.',
            'payment_method.in' => 'Phương thức thanh toán không hợp lệ.',
            'idempotency_key.min' => 'Khóa chống trùng không được để trống.',
            'idempotency_key.required' => 'Thiếu khóa chống tạo trùng đơn hàng.',
            'idempotency_key.max' => 'Khóa chống trùng không được quá 128 ký tự.',
        ];
    }
}

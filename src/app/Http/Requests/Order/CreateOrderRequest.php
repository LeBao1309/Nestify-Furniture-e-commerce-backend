<?php

declare(strict_types=1);

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

class CreateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Auth is handled by 'auth:sanctum' middleware.
        // Any authenticated + verified user can place an order.
        return true;
    }

    public function rules(): array
    {
        return [
            'address_id'   => ['required', 'integer', 'exists:addresses,id'],
            'voucher_code' => ['nullable', 'string', 'max:50'],
            'source'       => ['required', 'in:cart,scene'],
            'scene_id'     => ['required_if:source,scene', 'nullable', 'integer', 'exists:room_scenes,id'],
            'notes'        => ['nullable', 'string', 'max:500'],
            'payment_method' => ['nullable', 'in:payos,cod'],
        ];
    }

    public function messages(): array
    {
        return [
            'address_id.required'   => 'Vui lòng chọn địa chỉ giao hàng.',
            'address_id.exists'     => 'Địa chỉ không tồn tại.',
            'source.required'       => 'Vui lòng chọn nguồn đặt hàng.',
            'source.in'             => 'Nguồn đặt hàng không hợp lệ.',
            'scene_id.required_if'  => 'Vui lòng chọn phòng thiết kế khi đặt từ 3D planner.',
            'scene_id.exists'       => 'Phòng thiết kế không tồn tại.',
            'voucher_code.max'      => 'Mã giảm giá không được quá 50 ký tự.',
            'notes.max'             => 'Ghi chú không được quá 500 ký tự.',
            'payment_method.in'     => 'Phương thức thanh toán không hợp lệ.',
        ];
    }
}

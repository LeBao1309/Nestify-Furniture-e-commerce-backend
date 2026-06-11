<?php

declare(strict_types=1);

namespace App\Http\Requests\Voucher;

use Illuminate\Foundation\Http\FormRequest;

class StoreVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth:sanctum + check.permission:manage_vouchers handles authorization
    }

    public function rules(): array
    {
        return [
            'code'               => ['required', 'string', 'max:50', 'unique:vouchers,code'],
            'type'               => ['required', 'string', 'in:fixed,percentage'],
            'value'              => ['required', 'numeric', 'min:0'],
            'max_discount'       => ['nullable', 'numeric', 'min:0'],
            'min_order_value'    => ['nullable', 'numeric', 'min:0'],
            'max_usage_total'    => ['required', 'integer', 'min:1'],
            'max_usage_per_user' => ['required', 'integer', 'min:1'],
            'starts_at'          => ['nullable', 'date'],
            'expires_at'         => ['nullable', 'date', 'after_or_equal:starts_at'],
            'status'             => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.unique'              => 'Mã voucher đã tồn tại.',
            'type.in'                  => 'Loại voucher phải là fixed hoặc percentage.',
            'expires_at.after_or_equal' => 'Ngày hết hạn phải sau hoặc bằng ngày bắt đầu.',
        ];
    }
}

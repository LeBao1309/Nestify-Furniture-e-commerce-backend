<?php

declare(strict_types=1);

namespace App\Http\Requests\Voucher;

use Illuminate\Foundation\Http\FormRequest;

class UpdateVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth:sanctum + check.permission:manage_vouchers handles authorization
    }

    public function rules(): array
    {
        $id = $this->route('voucher');

        return [
            'code'               => ['sometimes', 'string', 'max:50', "unique:vouchers,code,{$id}"],
            'type'               => ['sometimes', 'string', 'in:fixed,percentage'],
            'value'              => ['sometimes', 'numeric', 'min:0'],
            'max_discount'       => ['nullable', 'numeric', 'min:0'],
            'min_order_value'    => ['nullable', 'numeric', 'min:0'],
            'max_usage_total'    => ['sometimes', 'integer', 'min:1'],
            'max_usage_per_user' => ['sometimes', 'integer', 'min:1'],
            'starts_at'          => ['nullable', 'date'],
            'expires_at'         => ['nullable', 'date'],
            'status'             => ['sometimes', 'string', 'in:active,inactive'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.unique' => 'Mã voucher đã tồn tại.',
            'type.in'     => 'Loại voucher phải là fixed hoặc percentage.',
        ];
    }
}

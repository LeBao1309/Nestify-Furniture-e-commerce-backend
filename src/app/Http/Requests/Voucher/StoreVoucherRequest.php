<?php

declare(strict_types=1);

namespace App\Http\Requests\Voucher;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth:sanctum + check.permission:manage_vouchers handles authorization
    }

    /**
     * The admin form sends min_order_value: null when the field is left blank
     * (Laravel's ConvertEmptyStringsToNull also turns '' into null). The column
     * is default(0) but NOT nullable, so an explicit null reaches the INSERT and
     * blows up with a NOT NULL violation (500). Coerce null → 0 here: 0 is the
     * column default and the intended "no minimum" semantic.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('min_order_value') && $this->input('min_order_value') === null) {
            $this->merge(['min_order_value' => 0]);
        }
    }

    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'unique:vouchers,code'],
            'type' => ['required', 'string', 'in:fixed,percentage'],
            'value' => ['required', 'numeric', 'min:0', Rule::when(
                $this->input('type') === 'percentage',
                ['max:100'],
                ['decimal:0', 'max:9999999999'],
            )],
            'max_discount' => ['nullable', 'numeric', 'decimal:0', 'min:0', 'max:9999999999'],
            'min_order_value' => ['nullable', 'numeric', 'decimal:0', 'min:0'],
            'max_usage_total' => ['required', 'integer', 'min:1'],
            'max_usage_per_user' => ['required', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'status' => ['sometimes', 'string', 'in:active,inactive'],
            'is_public' => ['sometimes', 'boolean'],
            'claim_required' => ['sometimes', 'boolean'],
            'stack_with_sale' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.unique' => 'Mã voucher đã tồn tại.',
            'type.in' => 'Loại voucher phải là fixed hoặc percentage.',
            'value.max' => $this->input('type') === 'percentage'
                ? 'Voucher phần trăm không được vượt quá 100%.'
                : 'Giá trị voucher vượt quá giới hạn cho phép.',
            'expires_at.after_or_equal' => 'Ngày hết hạn phải sau hoặc bằng ngày bắt đầu.',
        ];
    }
}

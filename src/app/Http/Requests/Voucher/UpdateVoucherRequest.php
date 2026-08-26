<?php

declare(strict_types=1);

namespace App\Http\Requests\Voucher;

use App\Models\Voucher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth:sanctum + check.permission:manage_vouchers handles authorization
    }

    /**
     * Coerce an explicit min_order_value: null → 0. The column is default(0) but
     * NOT nullable, so a blanked-out field would otherwise cause a NOT NULL
     * violation (500). Only fires when the key is present, so a partial update
     * that omits the field still preserves the stored value. See StoreVoucherRequest.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('min_order_value') && $this->input('min_order_value') === null) {
            $this->merge(['min_order_value' => 0]);
        }
    }

    public function rules(): array
    {
        $id = $this->route('voucher');
        $type = $this->input('type');

        if ($type === null && $this->has('value')) {
            $type = Voucher::query()->whereKey($id)->value('type');
        }

        return [
            'code' => ['sometimes', 'string', 'max:50', "unique:vouchers,code,{$id}"],
            'type' => ['sometimes', 'string', 'in:fixed,percentage'],
            'value' => ['sometimes', 'numeric', 'min:0', Rule::when(
                $type === 'percentage',
                ['max:100'],
                ['decimal:0', 'max:9999999999'],
            )],
            'max_discount' => ['nullable', 'numeric', 'decimal:0', 'min:0', 'max:9999999999'],
            'min_order_value' => ['nullable', 'numeric', 'decimal:0', 'min:0'],
            'max_usage_total' => ['sometimes', 'integer', 'min:1'],
            'max_usage_per_user' => ['sometimes', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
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
            'value.max' => 'Giá trị voucher vượt quá giới hạn cho phép; loại phần trăm không được vượt quá 100%.',
        ];
    }
}

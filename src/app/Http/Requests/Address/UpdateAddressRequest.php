<?php

declare(strict_types=1);

namespace App\Http\Requests\Address;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'recipient_name' => ['sometimes', 'string', 'max:100'],
            'phone' => ['sometimes', 'string', 'max:20'],
            'address_line1' => ['sometimes', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'string', 'max:100'],
            'province' => ['sometimes', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'recipient_name.max' => 'Tên người nhận không được vượt quá 100 ký tự.',
            'phone.max' => 'Số điện thoại không được vượt quá 20 ký tự.',
            'address_line1.max' => 'Địa chỉ không được vượt quá 255 ký tự.',
            'address_line2.max' => 'Địa chỉ (dòng 2) không được vượt quá 255 ký tự.',
            'city.max' => 'Thành phố không được vượt quá 100 ký tự.',
            'province.max' => 'Tỉnh/Thành không được vượt quá 100 ký tự.',
            'postal_code.max' => 'Mã bưu điện không được vượt quá 20 ký tự.',
        ];
    }
}

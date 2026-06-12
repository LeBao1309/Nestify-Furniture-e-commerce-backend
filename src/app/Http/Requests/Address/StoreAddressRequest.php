<?php

declare(strict_types=1);

namespace App\Http\Requests\Address;

use Illuminate\Foundation\Http\FormRequest;

class StoreAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'recipient_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:20'],
            'address_line1' => ['required', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'recipient_name.required' => 'Tên người nhận là bắt buộc.',
            'recipient_name.max' => 'Tên người nhận không được vượt quá 100 ký tự.',
            'phone.required' => 'Số điện thoại là bắt buộc.',
            'phone.max' => 'Số điện thoại không được vượt quá 20 ký tự.',
            'address_line1.required' => 'Địa chỉ là bắt buộc.',
            'address_line1.max' => 'Địa chỉ không được vượt quá 255 ký tự.',
            'address_line2.max' => 'Địa chỉ (dòng 2) không được vượt quá 255 ký tự.',
            'city.required' => 'Thành phố là bắt buộc.',
            'city.max' => 'Thành phố không được vượt quá 100 ký tự.',
            'province.required' => 'Tỉnh/Thành là bắt buộc.',
            'province.max' => 'Tỉnh/Thành không được vượt quá 100 ký tự.',
            'postal_code.max' => 'Mã bưu điện không được vượt quá 20 ký tự.',
        ];
    }
}

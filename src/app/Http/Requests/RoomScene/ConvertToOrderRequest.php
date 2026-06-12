<?php

declare(strict_types=1);

namespace App\Http\Requests\RoomScene;

use Illuminate\Foundation\Http\FormRequest;

class ConvertToOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'address_id' => ['required', 'integer', 'exists:addresses,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'address_id.required' => 'Vui lòng chọn địa chỉ giao hàng.',
            'address_id.exists'   => 'Địa chỉ không tồn tại.',
        ];
    }
}

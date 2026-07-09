<?php

declare(strict_types=1);

namespace App\Http\Requests\Cart;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AddCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth:sanctum middleware handles authentication
    }

    public function rules(): array
    {
        return [
            'variant_id'    => ['required', 'integer', 'exists:product_variants,id'],
            'quantity'      => ['required', 'integer', 'min:1', 'max:100'],
            // Ownership-scoped: a user may only tag a cart item with their OWN room.
            'room_scene_id' => ['nullable', 'integer',
                Rule::exists('room_scenes', 'id')->where('user_id', $this->user()?->id)],
        ];
    }

    public function messages(): array
    {
        return [
            'variant_id.required'   => 'Vui lòng chọn sản phẩm.',
            'variant_id.exists'     => 'Sản phẩm không tồn tại.',
            'quantity.required'     => 'Vui lòng nhập số lượng.',
            'quantity.min'          => 'Số lượng phải ít nhất là 1.',
            'quantity.max'          => 'Số lượng không được vượt quá 100.',
            'room_scene_id.exists'  => 'Phòng thiết kế không tồn tại hoặc không thuộc về bạn.',
        ];
    }
}

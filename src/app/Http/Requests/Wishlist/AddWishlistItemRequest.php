<?php

namespace App\Http\Requests\Wishlist;

use Illuminate\Foundation\Http\FormRequest;

class AddWishlistItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'variant_id'        => ['required', 'integer', 'exists:product_variants,id'],
            'notify_on_restock' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'variant_id.required' => 'Biến thể sản phẩm là bắt buộc.',
            'variant_id.exists'   => 'Biến thể sản phẩm không tồn tại.',
        ];
    }
}

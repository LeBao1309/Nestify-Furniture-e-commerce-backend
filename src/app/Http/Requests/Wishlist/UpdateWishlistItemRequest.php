<?php

declare(strict_types=1);

namespace App\Http\Requests\Wishlist;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWishlistItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'notify_on_restock' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'notify_on_restock.required' => 'Trạng thái thông báo khi có hàng là bắt buộc.',
            'notify_on_restock.boolean' => 'Trạng thái thông báo khi có hàng không hợp lệ.',
        ];
    }
}

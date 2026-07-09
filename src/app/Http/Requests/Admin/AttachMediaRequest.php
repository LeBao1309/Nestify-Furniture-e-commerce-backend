<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/admin/products/{product}/media/attach
 *
 * Attach one or more existing MediaLibrary assets to a product, optionally
 * tagging them to a variant of that same product in one step.
 */
final class AttachMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage_products') ?? false;
    }

    public function rules(): array
    {
        return [
            'media_asset_ids'   => ['required', 'array', 'min:1'],
            'media_asset_ids.*' => ['integer', 'exists:media_assets,id'],
            'variant_id'        => [
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')->where('product_id', $this->route('product')?->id),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'media_asset_ids.required' => 'Chọn ít nhất một ảnh.',
            'media_asset_ids.*.exists' => 'Ảnh không tồn tại trong thư viện.',
            'variant_id.exists'        => 'Phiên bản không thuộc sản phẩm này.',
        ];
    }
}

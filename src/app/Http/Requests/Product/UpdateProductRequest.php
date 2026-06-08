<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage_products') ?? false;
    }

    public function rules(): array
    {
        $productId = $this->route('id');

        return [
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'name'        => ['sometimes', 'string', 'max:255'],
            'slug'        => ['sometimes', 'string', 'max:255', 'alpha_dash', Rule::unique('products', 'slug')->ignore($productId)],
            'description' => ['nullable', 'string'],
            'attributes'  => ['nullable', 'array'],
            'status'      => ['sometimes', 'string', 'in:active,archived'],
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.exists' => 'Danh mục không tồn tại.',
            'name.max'           => 'Tên sản phẩm không được vượt quá 255 ký tự.',
            'slug.unique'        => 'Slug đã được sử dụng.',
            'slug.alpha_dash'    => 'Slug chỉ chứa chữ cái, số, dấu gạch ngang và gạch dưới.',
            'status.in'          => 'Trạng thái phải là active hoặc archived.',
        ];
    }
}

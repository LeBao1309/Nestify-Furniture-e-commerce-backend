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
        // The admin routes are registered via Route::apiResource('products', ...),
        // so the route parameter is named {product} — NOT {id}. Reading 'id' here
        // returned null, so ->ignore(null) left the slug unique check colliding with
        // the product's own row → every edit that resubmitted the unchanged slug 422'd.
        $productId = $this->route('product');

        return [
            'category_id' => ['sometimes', 'integer', 'exists:categories,id'],
            'name'        => ['sometimes', 'string', 'max:255'],
            'slug'        => ['sometimes', 'string', 'max:255', 'alpha_dash', Rule::unique('products', 'slug')->ignore($productId)],
            'description' => ['nullable', 'string'],
            'meta_title'       => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'focus_keyword'    => ['nullable', 'string', 'max:100'],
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
            'meta_title.max'       => 'Tiêu đề SEO không được vượt quá 70 ký tự.',
            'meta_description.max' => 'Mô tả SEO không được vượt quá 300 ký tự.',
            'focus_keyword.max'    => 'Từ khóa chính không được vượt quá 100 ký tự.',
        ];
    }
}

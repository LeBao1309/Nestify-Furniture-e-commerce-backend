<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

class CreateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage_products') ?? false;
    }

    public function rules(): array
    {
        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name'        => ['required', 'string', 'max:255'],
            'slug'        => ['required', 'string', 'max:255', 'alpha_dash', 'unique:products,slug'],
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
            'category_id.required' => 'Danh mục sản phẩm là bắt buộc.',
            'category_id.exists'   => 'Danh mục không tồn tại.',
            'name.required'        => 'Tên sản phẩm là bắt buộc.',
            'name.max'             => 'Tên sản phẩm không được vượt quá 255 ký tự.',
            'slug.required'        => 'Slug là bắt buộc.',
            'slug.unique'          => 'Slug đã được sử dụng.',
            'slug.alpha_dash'      => 'Slug chỉ chứa chữ cái, số, dấu gạch ngang và gạch dưới.',
            'status.in'            => 'Trạng thái phải là active hoặc archived.',
            'meta_title.max'       => 'Tiêu đề SEO không được vượt quá 70 ký tự.',
            'meta_description.max' => 'Mô tả SEO không được vượt quá 300 ký tự.',
            'focus_keyword.max'    => 'Từ khóa chính không được vượt quá 100 ký tự.',
        ];
    }
}

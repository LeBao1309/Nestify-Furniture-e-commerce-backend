<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSeoDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage_products') ?? false;
    }

    public function rules(): array
    {
        return [
            'description' => ['required', 'string'],
            'meta_title' => ['required', 'string', 'max:255'],
            'meta_description' => ['required', 'string', 'max:500'],
            'focus_keyword' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'description.required' => 'Vui lòng nhập mô tả sản phẩm.',
            'meta_title.required' => 'Vui lòng nhập tiêu đề SEO.',
            'meta_title.max' => 'Tiêu đề SEO không được vượt quá 255 ký tự.',
            'meta_description.required' => 'Vui lòng nhập mô tả SEO.',
            'meta_description.max' => 'Mô tả SEO không được vượt quá 500 ký tự.',
            'focus_keyword.max' => 'Từ khóa chính không được vượt quá 255 ký tự.',
        ];
    }
}

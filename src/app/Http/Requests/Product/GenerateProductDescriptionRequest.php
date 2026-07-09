<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

class GenerateProductDescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage_products') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:255'],
            'keyword' => ['nullable', 'string', 'max:100'],
            'attributes' => ['nullable', 'array'],
            // Which field to draft; defaults to the full set for backward compatibility.
            'field' => ['nullable', 'in:all,description,meta_title,meta_description'],
            // Current draft description — context for single-field generation.
            'description' => ['nullable', 'string'],
            // Writing voice applied to the generation.
            'tone' => ['nullable', 'in:sang_trong,than_thien,toi_gian'],
            // Number of full-draft variations to return (>1 → { drafts: [...] }).
            'count' => ['nullable', 'integer', 'min:1', 'max:3'],
            // Product image URLs used as visual context (multimodal). https-only downstream.
            'image_urls' => ['nullable', 'array', 'max:4'],
            'image_urls.*' => ['url'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Cần có tên sản phẩm để AI tạo mô tả.',
        ];
    }
}

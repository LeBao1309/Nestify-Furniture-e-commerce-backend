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
            'variant_options'                  => ['nullable', 'array'],
            'variant_options.*.name'           => ['required_with:variant_options', 'string', 'max:100'],
            'variant_options.*.type'           => ['required_with:variant_options', 'in:text,color'],
            'variant_options.*.values'         => ['required_with:variant_options', 'array', 'min:1'],
            'variant_options.*.values.*.label' => ['required', 'string', 'max:100'],
            'variant_options.*.values.*.hex'   => ['nullable', 'regex:/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/'],
            'status'      => ['sometimes', 'string', 'in:active,archived'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $options = $this->input('variant_options');
            if (! is_array($options) || $options === []) {
                return;
            }

            foreach ($options as $i => $option) {
                if (! is_array($option)) {
                    continue;
                }
                $type   = $option['type'] ?? null;
                $labels = array_column($option['values'] ?? [], 'label');
                if (count($labels) !== count(array_unique($labels))) {
                    $validator->errors()->add("variant_options.$i.values", 'Các giá trị trong một thuộc tính không được trùng nhau.');
                }
                if ($type === 'color') {
                    foreach (($option['values'] ?? []) as $j => $value) {
                        if (empty($value['hex'])) {
                            $validator->errors()->add("variant_options.$i.values.$j.hex", 'Thuộc tính màu cần mã màu (hex).');
                        }
                    }
                }
            }
            $names = array_column($options, 'name');
            if (count($names) !== count(array_unique($names))) {
                $validator->errors()->add('variant_options', 'Tên thuộc tính không được trùng nhau.');
            }
        });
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

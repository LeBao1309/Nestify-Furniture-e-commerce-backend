<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\ProductVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ConfirmVariantModelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage_products') === true;
    }

    public function rules(): array
    {
        return [
            'staging_token' => ['required', 'string'],
            'axis_map' => ['required', 'array:width,height,depth'],
            'axis_map.width' => ['required', Rule::in(['x', 'y', 'z'])],
            'axis_map.height' => ['required', Rule::in(['x', 'y', 'z'])],
            'axis_map.depth' => ['required', Rule::in(['x', 'y', 'z'])],
            'reference_dimension' => ['required', Rule::in(['width', 'height', 'depth'])],
            'reference_value_cm' => ['required', 'numeric', 'gt:0'],
            'confirmed' => ['required', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $axes = array_values($this->input('axis_map', []));
            if (count(array_unique($axes)) !== 3) {
                $validator->errors()->add(
                    'axis_map',
                    'Chiều rộng, chiều cao và chiều sâu phải tương ứng với ba trục X, Y, Z khác nhau.',
                );

                return;
            }

            $variant = $this->route('variant');
            if (! $variant instanceof ProductVariant) {
                return;
            }

            $enforcementStartedAt = config('furniture_dimensions.leaf_enforcement_started_at');
            if ($variant->created_at?->lt($enforcementStartedAt)) {
                return;
            }

            $category = $variant->product()->with('category')->first()?->category;
            if ($category !== null && $category->children()->exists()) {
                $validator->errors()->add(
                    'category',
                    'Sản phẩm phải thuộc một danh mục con cụ thể trước khi xác nhận kích thước mô hình 3D.',
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'staging_token.required' => 'Phiên tải mô hình không tồn tại.',
            'axis_map.required' => 'Vui lòng xác nhận trục cho từng chiều.',
            'reference_dimension.in' => 'Chiều tham chiếu không hợp lệ.',
            'reference_value_cm.gt' => 'Kích thước thực phải lớn hơn 0 cm.',
            'confirmed.required' => 'Trạng thái xác nhận là bắt buộc.',
        ];
    }
}

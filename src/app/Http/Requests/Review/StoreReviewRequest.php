<?php

namespace App\Http\Requests\Review;

use Illuminate\Foundation\Http\FormRequest;

class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'color_accuracy' => ['nullable', 'string', 'in:accurate,slightly_different,very_different'],
            'size_fit' => ['nullable', 'string', 'in:as_expected,larger,smaller'],
            'material_quality' => ['nullable', 'integer', 'min:1', 'max:5'],
            'delivery_experience' => ['nullable', 'integer', 'min:1', 'max:5'],
            'usage_duration' => ['nullable', 'string', 'in:under_month,one_to_six_months,over_six_months'],
        ];
    }

    public function messages(): array
    {
        return [
            'order_id.required' => 'Đơn hàng là bắt buộc để đánh giá.',
            'order_id.exists' => 'Đơn hàng không tồn tại.',
            'rating.required' => 'Điểm đánh giá là bắt buộc.',
            'rating.min' => 'Điểm đánh giá tối thiểu là 1.',
            'rating.max' => 'Điểm đánh giá tối đa là 5.',
            'body.required' => 'Nội dung đánh giá là bắt buộc.',
            'body.max' => 'Nội dung đánh giá không được vượt quá 5000 ký tự.',
            'title.max' => 'Tiêu đề không được vượt quá 200 ký tự.',
        ];
    }
}

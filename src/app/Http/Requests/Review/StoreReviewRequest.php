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
            'rating'   => ['required', 'integer', 'min:1', 'max:5'],
            'title'    => ['nullable', 'string', 'max:200'],
            'body'     => ['required', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'order_id.required' => 'Đơn hàng là bắt buộc để đánh giá.',
            'order_id.exists'   => 'Đơn hàng không tồn tại.',
            'rating.required'   => 'Điểm đánh giá là bắt buộc.',
            'rating.min'        => 'Điểm đánh giá tối thiểu là 1.',
            'rating.max'        => 'Điểm đánh giá tối đa là 5.',
            'body.required'     => 'Nội dung đánh giá là bắt buộc.',
            'body.max'          => 'Nội dung đánh giá không được vượt quá 5000 ký tự.',
            'title.max'         => 'Tiêu đề không được vượt quá 200 ký tự.',
        ];
    }
}

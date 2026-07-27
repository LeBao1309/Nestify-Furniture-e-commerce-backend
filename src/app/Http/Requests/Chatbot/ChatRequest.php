<?php

declare(strict_types=1);

namespace App\Http\Requests\Chatbot;

use Illuminate\Foundation\Http\FormRequest;

class ChatRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'min:1', 'max:1000'],
            'history' => ['sometimes', 'array', 'max:6'],
            'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.text' => ['required', 'string', 'min:1', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'message.required' => 'Vui lòng nhập câu hỏi.',
            'message.string'   => 'Câu hỏi không hợp lệ.',
            'message.max'      => 'Câu hỏi tối đa 1000 ký tự.',
            'history.max'      => 'Chỉ gửi tối đa 6 lượt hội thoại gần nhất.',
        ];
    }
}

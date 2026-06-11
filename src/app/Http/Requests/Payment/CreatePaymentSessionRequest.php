<?php

declare(strict_types=1);

namespace App\Http\Requests\Payment;

use Illuminate\Foundation\Http\FormRequest;

class CreatePaymentSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'gateway'    => ['required', 'string', 'in:payos,stripe'],
            'return_url' => ['required', 'url'],
        ];
    }

    public function messages(): array
    {
        return [
            'gateway.in' => 'Gateway không hợp lệ. Giá trị chấp nhận: payos, stripe.',
        ];
    }
}

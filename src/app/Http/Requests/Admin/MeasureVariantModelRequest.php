<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class MeasureVariantModelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage_products') === true;
    }

    public function rules(): array
    {
        return ['staging_token' => ['required', 'string']];
    }

    public function messages(): array
    {
        return ['staging_token.required' => 'Phiên tải mô hình không tồn tại.'];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['processing', 'shipped', 'delivered', 'delivery_failed', 'returned_to_store', 'cancelled'])],
            'carrier_name' => ['nullable', 'required_if:status,shipped', 'string', 'max:100'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'reason' => [Rule::requiredIf(fn () => $this->input('status') === 'delivery_failed'), 'nullable', 'string', 'min:3', 'max:500'],
        ];
    }
}

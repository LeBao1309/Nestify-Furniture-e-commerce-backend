<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // name is immutable on update — only display_name + permission set change.
    public function rules(): array
    {
        return [
            'display_name'  => ['required', 'string', 'max:255'],
            'permissions'   => ['array'],
            'permissions.*' => ['string', 'exists:permissions,slug'],
        ];
    }
}

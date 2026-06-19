<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'             => ['required', 'string', 'max:255'],
            // Password change is optional; when a new password is given the current
            // one must be supplied and correct (`current_password` checks the hash).
            'current_password' => ['required_with:password', 'current_password'],
            'password'         => ['nullable', 'string', 'min:10', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'             => 'Vui lòng nhập tên.',
            'current_password.required_with' => 'Vui lòng nhập mật khẩu hiện tại để đổi mật khẩu.',
            'current_password.current_password' => 'Mật khẩu hiện tại không đúng.',
            'password.min'              => 'Mật khẩu mới phải có ít nhất 10 ký tự.',
            'password.confirmed'        => 'Xác nhận mật khẩu mới không khớp.',
        ];
    }
}

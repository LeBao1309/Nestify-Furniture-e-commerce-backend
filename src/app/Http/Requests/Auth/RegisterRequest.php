<?php
declare(strict_types=1);

namespace App\Http\Requests\Auth;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email:rfc,dns', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique'         => 'Email này đã được sử dụng.',
            'password.min'         => 'Mật khẩu phải có ít nhất 10 ký tự.',
            'password.confirmed'   => 'Xác nhận mật khẩu không khớp.',
        ];
    }
}

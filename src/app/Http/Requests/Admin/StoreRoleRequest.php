<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    // Derive the immutable machine name from the display name, then validate its
    // uniqueness through the normal rules() path (avoids the withValidator/addRules
    // antipattern). Vietnamese diacritics are ASCII-folded by Str::slug.
    protected function prepareForValidation(): void
    {
        $this->merge(['name' => Str::slug((string) $this->input('display_name'), '_')]);
    }

    public function rules(): array
    {
        return [
            'display_name'  => ['required', 'string', 'max:255'],
            'name'          => ['required', 'string', 'max:255', 'unique:roles,name'],
            'permissions'   => ['array'],
            'permissions.*' => ['string', 'exists:permissions,slug'],
        ];
    }

    public function messages(): array
    {
        // `name` is auto-derived from `display_name`, so surface the collision against
        // the field the admin actually typed, in Vietnamese.
        return [
            'name.unique'        => 'Tên vai trò này đã tồn tại. Hãy chọn tên hiển thị khác.',
            'display_name.required' => 'Vui lòng nhập tên hiển thị cho vai trò.',
        ];
    }
}

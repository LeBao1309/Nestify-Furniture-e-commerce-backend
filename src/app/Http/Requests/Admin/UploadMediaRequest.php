<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates an admin media upload request.
 *
 * Decision: authorization is checked via $user->can() to stay consistent with
 * the rest of the admin FormRequests (see CreateProductRequest). The middleware
 * already guards the route, but having it here provides a safety net and
 * self-documents the permission requirement at the request level.
 *
 * Decision: We use `withValidator()` to add conditional mime/size rules based on
 * the `type` field value rather than Rule::when(), because Rule::when() runs
 * before the initial `type` field passes validation, which may cause confusing
 * 422 responses when `type` itself is invalid.
 */
final class UploadMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage_products') ?? false;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(['image', 'video'])],
            'file' => ['required', 'file'],
        ];
    }

    /**
     * Apply conditional mime/size rules after base validation succeeds.
     *
     * Decision: withValidator() is used here instead of `sometimes` because
     * we need the validated value of `type` to determine which additional rules
     * to apply. This keeps the logic explicit and easy to unit-test.
     */
    public function withValidator(\Illuminate\Contracts\Validation\Validator $validator): void
    {
        $validator->after(function (\Illuminate\Contracts\Validation\Validator $v) {
            // Only run conditional rules when `type` itself passed validation
            if ($v->errors()->has('type') || $v->errors()->has('file')) {
                return;
            }

            $type = $this->input('type');

            if ($type === 'image') {
                $v->addRules([
                    'file' => [
                        'mimes:jpg,jpeg,png,webp',
                        'max:5120', // 5 MB in kilobytes
                    ],
                ]);
            } elseif ($type === 'video') {
                $v->addRules([
                    'file' => [
                        'mimes:mp4,mov,webm',
                        'max:102400', // 100 MB in kilobytes
                    ],
                ]);
            }
        });
    }

    public function messages(): array
    {
        return [
            'type.required'  => 'Loại media là bắt buộc.',
            'type.in'        => 'Loại media phải là image hoặc video.',
            'file.required'  => 'File upload là bắt buộc.',
            'file.file'      => 'Dữ liệu gửi lên phải là file.',
            'file.mimes'     => 'Định dạng file không được hỗ trợ.',
            'file.max'       => 'File vượt quá kích thước cho phép.',
        ];
    }
}

<?php
declare(strict_types=1);
namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UploadLibraryMediaRequest extends FormRequest
{
    public function authorize(): bool { return $this->user()?->can('manage_products') ?? false; }

    public function rules(): array
    {
        return [
            'type'     => ['required', 'string', Rule::in(['image', 'video'])],
            'file'     => $this->fileRulesForType($this->input('type')),
            'alt_text' => ['nullable', 'string', 'max:255'],
        ];
    }

    private function fileRulesForType(mixed $type): array
    {
        return match ($type) {
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'video' => ['required', 'file', 'mimes:mp4,mov,webm', 'max:102400'],
            default => ['required', 'file'],
        };
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Loại media là bắt buộc.',
            'type.in'       => 'Loại media phải là image hoặc video.',
            'file.required' => 'File upload là bắt buộc.',
            'file.mimes'    => 'Định dạng file không được hỗ trợ.',
            'file.max'      => 'File vượt quá kích thước cho phép.',
        ];
    }
}

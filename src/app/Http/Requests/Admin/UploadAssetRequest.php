<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a generic admin asset upload (POST /api/admin/uploads).
 *
 * The endpoint is kind-driven so the same pipeline serves category images today
 * and product videos / 3D models later. Each kind carries its own mime + size
 * limit; the matching Cloudinary resource_type lives in MediaService.
 *
 * Decision: the per-kind file rules are built directly in rules() from the `kind`
 * input rather than via withValidator()/addRules(). Rules added inside an after()
 * callback are NOT re-validated by Laravel (the rule loop has already run), so the
 * mime/size limits would silently not be enforced. Building them up front keeps the
 * limits real. An invalid `kind` falls back to the base file rules and is caught by
 * the kind `Rule::in` error.
 *
 * Decision: authorize() accepts either content-management permission so the
 * endpoint is not coupled to a single domain. The route middleware
 * (check.permission) remains the primary gate.
 */
final class UploadAssetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->can('manage_categories') || $user->can('manage_products'));
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(['image', 'video', 'model'])],
            'file' => $this->fileRulesForKind($this->input('kind')),
        ];
    }

    /**
     * Per-kind mime + size limits. An unknown/missing kind gets the base rules; the
     * kind `Rule::in` failure is what surfaces to the client in that case.
     *
     * @return list<string>
     */
    private function fileRulesForKind(mixed $kind): array
    {
        return match ($kind) {
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],   // 5 MB
            'video' => ['required', 'file', 'mimes:mp4,mov,webm', 'max:102400'],      // 100 MB
            'model' => ['required', 'file', 'mimes:glb,gltf,usdz', 'max:51200'],      // 50 MB
            default => ['required', 'file'],
        };
    }

    public function messages(): array
    {
        return [
            'kind.required' => 'Loại tệp là bắt buộc.',
            'kind.in'       => 'Loại tệp phải là image, video hoặc model.',
            'file.required' => 'File upload là bắt buộc.',
            'file.file'     => 'Dữ liệu gửi lên phải là file.',
            'file.mimes'    => 'Định dạng file không được hỗ trợ.',
            'file.max'      => 'File vượt quá kích thước cho phép.',
        ];
    }
}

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
 * Decision: the per-type mime/size rules are built directly in rules() from the
 * `type` input rather than via withValidator()/addRules(). Rules added inside an
 * after() callback are NOT re-validated by Laravel (the rule loop has already run),
 * so the mime/size limits silently went unenforced — a 6 MB or wrong-mime file
 * slipped straight through to Cloudinary. Building them up front keeps the limits
 * real. An invalid `type` falls back to the base file rules and is surfaced by the
 * `type` Rule::in error. Mirrors UploadAssetRequest (POST /api/admin/uploads).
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
            'file' => $this->fileRulesForType($this->input('type')),
            // Optional variant tag. NULL/absent = agnostic. When present it must be
            // a variant of THIS product (route-bound) — never another product's.
            'variant_id' => [
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')->where('product_id', $this->route('product')?->id),
            ],
        ];
    }

    /**
     * Per-type mime + size limits. An unknown/missing type gets the base rules; the
     * `type` Rule::in failure is what surfaces to the client in that case.
     *
     * @return list<string>
     */
    private function fileRulesForType(mixed $type): array
    {
        return match ($type) {
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],   // 5 MB
            'video' => ['required', 'file', 'mimes:mp4,mov,webm', 'max:102400'],      // 100 MB
            default => ['required', 'file'],
        };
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
            'variant_id.exists' => 'Phiên bản không thuộc sản phẩm này.',
        ];
    }
}

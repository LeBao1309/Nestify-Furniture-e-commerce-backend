<?php

declare(strict_types=1);

namespace App\Http\Requests\RoomScene;

use App\Rules\IdentityFurnitureScale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoomSceneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'room_type' => ['sometimes', 'string', Rule::in(['living_room', 'bedroom', 'dining_room', 'kitchen', 'workspace', 'nursery', 'entryway', 'other'])],
            'width' => ['sometimes', 'numeric', 'min:0.01', 'max:999999.99'],
            'depth' => ['sometimes', 'numeric', 'min:0.01', 'max:999999.99'],
            'height' => ['sometimes', 'numeric', 'min:0.01', 'max:999999.99'],
            'wall_back' => ['sometimes', 'boolean'],
            'wall_left' => ['sometimes', 'boolean'],
            'wall_right' => ['sometimes', 'boolean'],

            'items' => ['sometimes', 'array'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.position.x' => ['nullable', 'numeric'],
            'items.*.position.y' => ['nullable', 'numeric'],
            'items.*.position.z' => ['nullable', 'numeric'],
            'items.*.rotation.x' => ['nullable', 'numeric'],
            'items.*.rotation.y' => ['nullable', 'numeric'],
            'items.*.rotation.z' => ['nullable', 'numeric'],
            'items.*.scale.x' => ['nullable', 'numeric', new IdentityFurnitureScale],
            'items.*.scale.y' => ['nullable', 'numeric', new IdentityFurnitureScale],
            'items.*.scale.z' => ['nullable', 'numeric', new IdentityFurnitureScale],
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.variant_id.exists' => 'Sản phẩm không tồn tại.',
            'room_type.in' => 'Loại phòng không hợp lệ.',
        ];
    }
}

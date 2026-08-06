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
            'obstacles' => ['sometimes', 'array', 'max:50'],
            'obstacles.*.id' => ['required', 'string', 'max:64'],
            'obstacles.*.type' => ['required', Rule::in(['column', 'cutout', 'restricted', 'door_swing'])],
            'obstacles.*.x' => ['required', 'numeric', 'between:-30,30'],
            'obstacles.*.z' => ['required', 'numeric', 'between:-30,30'],
            'obstacles.*.width' => ['required', 'numeric', 'between:0.1,30'],
            'obstacles.*.depth' => ['required', 'numeric', 'between:0.1,30'],
            'obstacles.*.rotation' => ['sometimes', 'numeric', 'between:-6.2832,6.2832'],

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

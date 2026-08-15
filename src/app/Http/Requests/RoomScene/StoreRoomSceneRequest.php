<?php

declare(strict_types=1);

namespace App\Http\Requests\RoomScene;

use App\Rules\IdentityFurnitureScale;
use App\Support\RoomGeometryValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoomSceneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'room_type' => ['sometimes', 'string', Rule::in(['living_room', 'bedroom', 'dining_room', 'kitchen', 'workspace', 'nursery', 'entryway', 'other'])],
            'width' => ['required', 'numeric', 'between:2,30'],
            'depth' => ['required', 'numeric', 'between:2,30'],
            'height' => ['required', 'numeric', 'between:2,5'],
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

            'items' => ['nullable', 'array'],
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

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) return;
            RoomGeometryValidator::validate(
                $validator,
                (float) $this->input('width'),
                (float) $this->input('depth'),
                $this->input('items', []),
                $this->input('obstacles', []),
            );
        });
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên phòng.',
            'width.required' => 'Vui lòng nhập chiều rộng phòng.',
            'depth.required' => 'Vui lòng nhập chiều sâu phòng.',
            'height.required' => 'Vui lòng nhập chiều cao phòng.',
            'items.*.variant_id.exists' => 'Sản phẩm không tồn tại.',
            'room_type.in' => 'Loại phòng không hợp lệ.',
        ];
    }
}

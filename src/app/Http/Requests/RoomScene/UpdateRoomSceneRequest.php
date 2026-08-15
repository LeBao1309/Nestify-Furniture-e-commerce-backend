<?php

declare(strict_types=1);

namespace App\Http\Requests\RoomScene;

use App\Rules\IdentityFurnitureScale;
use App\Models\RoomScene;
use App\Support\RoomGeometryValidator;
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
            'width' => ['sometimes', 'numeric', 'between:2,30'],
            'depth' => ['sometimes', 'numeric', 'between:2,30'],
            'height' => ['sometimes', 'numeric', 'between:2,5'],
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

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) return;
            $sceneId = $this->route('id') ?? $this->route('room_scene');
            $scene = RoomScene::with('items')->find($sceneId);
            if (! $scene) return;

            $items = $this->has('items') ? $this->input('items', []) : $scene->items->map(fn ($item) => [
                'variant_id' => $item->variant_id,
                'position' => ['x' => $item->pos_x, 'y' => $item->pos_y, 'z' => $item->pos_z],
                'rotation' => ['x' => $item->rot_x, 'y' => $item->rot_y, 'z' => $item->rot_z],
            ])->all();

            RoomGeometryValidator::validate(
                $validator,
                (float) $this->input('width', $scene->width),
                (float) $this->input('depth', $scene->depth),
                $items,
                $this->has('obstacles') ? $this->input('obstacles', []) : ($scene->obstacles ?? []),
            );
        });
    }

    public function messages(): array
    {
        return [
            'items.*.variant_id.exists' => 'Sản phẩm không tồn tại.',
            'room_type.in' => 'Loại phòng không hợp lệ.',
        ];
    }
}

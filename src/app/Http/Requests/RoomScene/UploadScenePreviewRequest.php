<?php

declare(strict_types=1);

namespace App\Http\Requests\RoomScene;

use Illuminate\Foundation\Http\FormRequest;

class UploadScenePreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }
}

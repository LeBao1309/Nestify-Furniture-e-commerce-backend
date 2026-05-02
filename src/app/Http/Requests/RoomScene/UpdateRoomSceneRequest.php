<?php
namespace App\Http\Requests\RoomScene;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRoomSceneRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [];
    }
}

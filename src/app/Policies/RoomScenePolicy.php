<?php
namespace App\Policies;
use App\Models\RoomScene;
use App\Models\User;

class RoomScenePolicy
{
    public function update(User $user, RoomScene $scene): bool { return $user->id === $scene->user_id; }
    public function delete(User $user, RoomScene $scene): bool { return $user->id === $scene->user_id; }
}

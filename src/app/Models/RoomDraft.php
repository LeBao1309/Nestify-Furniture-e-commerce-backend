<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RoomDraft extends Model
{
    protected $fillable = ['token_hash', 'payload', 'expires_at', 'claimed_at'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'expires_at' => 'datetime',
            'claimed_at' => 'datetime',
        ];
    }
}

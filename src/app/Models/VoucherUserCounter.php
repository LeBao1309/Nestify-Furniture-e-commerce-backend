<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VoucherUserCounter extends Model
{
    protected $fillable = ['voucher_id', 'user_id', 'used_count'];
    protected $casts = ['used_count' => 'integer'];
}

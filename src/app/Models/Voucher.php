<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VoucherType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'type', 'value', 'max_discount', 'min_order_value', 'max_usage_total', 'current_usage', 'max_usage_per_user', 'starts_at', 'expires_at', 'status', 'is_public', 'claim_required', 'stack_with_sale'];

    protected $casts = ['type' => VoucherType::class, 'value' => 'decimal:2', 'max_discount' => 'decimal:2', 'starts_at' => 'datetime', 'expires_at' => 'datetime', 'is_public' => 'boolean', 'claim_required' => 'boolean', 'stack_with_sale' => 'boolean'];

    public function usages()
    {
        return $this->hasMany(VoucherUsage::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function claims()
    {
        return $this->hasMany(UserVoucher::class);
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}

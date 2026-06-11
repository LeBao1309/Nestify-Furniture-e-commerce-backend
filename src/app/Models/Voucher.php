<?php

declare(strict_types=1);

namespace App\Models;
use App\Enums\VoucherType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Voucher extends Model
{
    use HasFactory;
    protected $fillable = ['code','type','value','max_discount','min_order_value','max_usage_total','current_usage','max_usage_per_user','starts_at','expires_at','status'];
    protected $casts    = ['type' => VoucherType::class, 'value' => 'decimal:2', 'max_discount' => 'decimal:2', 'starts_at' => 'datetime', 'expires_at' => 'datetime'];

    public function usages() { return $this->hasMany(VoucherUsage::class); }
    public function orders() { return $this->hasMany(Order::class); }
    public function scopeActive($query) { return $query->where('status', 'active'); }
}

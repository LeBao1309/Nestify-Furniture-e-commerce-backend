<?php
namespace App\Models;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = ['order_id','gateway','gateway_transaction_id','status','amount','raw_response'];
    protected $casts    = ['status' => PaymentStatus::class, 'amount' => 'decimal:2', 'raw_response' => 'array'];

    public function order() { return $this->belongsTo(Order::class); }
}

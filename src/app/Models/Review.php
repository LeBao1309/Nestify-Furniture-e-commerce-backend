<?php
namespace App\Models;
use App\Enums\ReviewStatus;
use App\Observers\ReviewObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

#[ObservedBy(ReviewObserver::class)]
class Review extends Model
{
    use HasFactory;
    protected $fillable = ['product_id','user_id','order_id','rating','title','body','status'];
    protected $casts    = ['status' => ReviewStatus::class, 'rating' => 'integer'];

    public function product()  { return $this->belongsTo(Product::class); }
    public function user()     { return $this->belongsTo(User::class); }
    public function order()    { return $this->belongsTo(Order::class); }
    public function comments() { return $this->hasMany(ReviewComment::class); }

    public function scopeApproved($query) { return $query->where('status', ReviewStatus::Approved); }
}

<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Address extends Model
{
    use HasFactory;
    protected $fillable = ['user_id','recipient_name','phone','address_line1','address_line2','city','province','postal_code','is_default'];
    protected $casts    = ['is_default' => 'boolean'];

    public function user() { return $this->belongsTo(User::class); }
}

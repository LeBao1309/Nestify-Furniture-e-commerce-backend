<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class RoomScene extends Model
{
    use HasFactory;
    protected $fillable = ['user_id','name','description','room_type','width','depth','height','share_token','is_public','preview_url','preview_public_id','wall_back','wall_left','wall_right','obstacles'];
    protected $casts    = ['is_public' => 'boolean', 'width' => 'decimal:2', 'depth' => 'decimal:2', 'height' => 'decimal:2', 'wall_back' => 'boolean', 'wall_left' => 'boolean', 'wall_right' => 'boolean', 'obstacles' => 'array'];

    public function user()  { return $this->belongsTo(User::class); }
    public function items() { return $this->hasMany(RoomSceneItem::class); }
    public function scopePublic($query) { return $query->where('is_public', true)->whereNotNull('share_token'); }
}

<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class RoomSceneItem extends Model
{
    use HasFactory;
    protected $fillable = ['room_scene_id','variant_id','pos_x','pos_y','pos_z','rot_x','rot_y','rot_z','scale_x','scale_y','scale_z'];
    protected $casts    = ['pos_x'=>'decimal:2','pos_y'=>'decimal:2','pos_z'=>'decimal:2','rot_x'=>'decimal:2','rot_y'=>'decimal:2','rot_z'=>'decimal:2','scale_x'=>'decimal:2','scale_y'=>'decimal:2','scale_z'=>'decimal:2'];

    public function scene()   { return $this->belongsTo(RoomScene::class, 'room_scene_id'); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}

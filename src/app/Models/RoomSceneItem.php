<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class RoomSceneItem extends Model
{
    protected $fillable = ['room_scene_id','variant_id','pos_x','pos_y','pos_z','rot_x','rot_y','rot_z','scale_x','scale_y','scale_z'];
    protected $casts    = ['pos_x'=>'decimal:4','pos_y'=>'decimal:4','pos_z'=>'decimal:4','rot_x'=>'decimal:4','rot_y'=>'decimal:4','rot_z'=>'decimal:4','scale_x'=>'decimal:4','scale_y'=>'decimal:4','scale_z'=>'decimal:4'];

    public function scene()   { return $this->belongsTo(RoomScene::class, 'room_scene_id'); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}

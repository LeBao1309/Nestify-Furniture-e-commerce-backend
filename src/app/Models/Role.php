<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Role extends Model
{
    use HasFactory;
    protected $fillable = ['name', 'display_name'];

    public function users()       { return $this->belongsToMany(User::class, 'user_role'); }
    public function permissions() { return $this->belongsToMany(Permission::class, 'role_permission'); }
}

<?php
namespace App\Models;
use App\Enums\OutboxEventStatus;
use App\Enums\EventType;
use Illuminate\Database\Eloquent\Model;

class OutboxEvent extends Model
{
    protected $fillable = ['entity_type','entity_id','event_type','status','attempts','processed_at','error_message'];
    protected $casts    = ['status' => OutboxEventStatus::class, 'event_type' => EventType::class, 'processed_at' => 'datetime'];

    public function scopePending($query)    { return $query->whereIn('status', [OutboxEventStatus::Pending, OutboxEventStatus::Failed]); }
}

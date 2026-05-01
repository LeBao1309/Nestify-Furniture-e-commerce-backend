<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class Embedding extends Model
{
    protected $fillable = ['entity_type','entity_id','chunk_index','content','model_version'];
    // embedding vector column is handled via raw DB queries (pgvector)
}

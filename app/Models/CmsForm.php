<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CmsForm extends Model
{
    protected $fillable = ['public_id','name','revision','published_revision','archived_at'];
    protected $casts = ['revision'=>'integer','published_revision'=>'integer','archived_at'=>'datetime'];
    public function versions() { return $this->hasMany(CmsFormVersion::class); }
    public function getActivityName(): string { return $this->name; }
}

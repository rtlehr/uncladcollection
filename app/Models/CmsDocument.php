<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CmsDocument extends Model {
    protected $fillable=['public_id','title','description','category','thumbnail_url','path','filename','extension','size','enabled','access'];
    protected $hidden=['path'];
    protected $casts=['enabled'=>'boolean','size'=>'integer','download_count'=>'integer'];
    public function getActivityName(): string { return $this->title; }
    public function metadata(): array {
        return $this->only(['public_id','title','description','category','thumbnail_url','extension','size','access','enabled']);
    }
}

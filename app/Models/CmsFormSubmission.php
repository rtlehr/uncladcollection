<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CmsFormSubmission extends Model {
    protected $fillable=['status','read_at'];
    protected $casts=['answers'=>'array','read_at'=>'datetime'];
    public function version(){return $this->belongsTo(CmsFormVersion::class,'cms_form_version_id');}
    public function getActivityName(): string {return 'Form submission #'.$this->id;}
}

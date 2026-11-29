<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CmsFormVersion extends Model
{
    protected $fillable = ['cms_form_id','revision','definition','created_by_user_id'];
    protected $casts = ['definition'=>'array','revision'=>'integer'];
}

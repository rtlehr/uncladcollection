<?php
use App\Models\CmsForm;
use App\Models\CmsFormSubmission;
use App\Services\Cms\FormDeliveryService;
use App\Services\Cms\FormDefinitionValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
function deliveryFixture():array {
 $key=(string)Str::uuid();$f=CmsForm::create(['name'=>'Inquiry','public_id'=>(string)Str::uuid(),'revision'=>1,'published_revision'=>1]);
 $d=['title'=>'Inquiry','submit_label'=>'Send','success'=>'Thanks','fields'=>[['id'=>$key,'type'=>'email','label'=>'Email','required'=>true,'options'=>[]]],'notifications'=>['staff'=>['staff@example.com'],'respondent_field'=>$key,'body'=>'<p>Reference {reference}</p>']];
 $v=$f->versions()->create(['revision'=>1,'definition'=>$d]);$id=DB::table('cms_form_submissions')->insertGetId(['cms_form_version_id'=>$v->id,'answers'=>json_encode([$key=>'guest@example.com']),'created_at'=>now(),'updated_at'=>now()]);return [$f,$d,CmsFormSubmission::findOrFail($id)];
}
it('keeps notification configuration private',function(){[$f]=deliveryFixture();$this->getJson('/cms-forms/'.$f->public_id)->assertOk()->assertJsonMissingPath('definition.notifications');});
it('validates configured email field references',function(){[,$d]=deliveryFixture();expect(app(FormDefinitionValidator::class)->validate($d)['notifications']['staff'])->toBe(['staff@example.com']);$d['notifications']['respondent_field']=(string)Str::uuid();expect(fn()=>app(FormDefinitionValidator::class)->validate($d))->toThrow(\Illuminate\Validation\ValidationException::class);});
it('records failed delivery without removing the submission and skips unverified acknowledgments',function(){[,, $s]=deliveryFixture();Mail::shouldReceive('raw')->once()->andThrow(new \RuntimeException('mail unavailable'));app(FormDeliveryService::class)->deliver($s);$this->assertDatabaseHas('cms_form_delivery_attempts',['cms_form_submission_id'=>$s->id,'kind'=>'staff','status'=>'failed']);$this->assertDatabaseCount('cms_form_delivery_attempts',1);$this->assertDatabaseHas('cms_form_submissions',['id'=>$s->id]);});
it('creates a native workbook with literal cell values',function(){if(!class_exists(\ZipArchive::class))$this->markTestSkipped('PHP zip extension missing');$path=app(\App\Services\Cms\SubmissionWorkbook::class)->create([['Answer'],['=2+2']]);try{$zip=new \ZipArchive();expect($zip->open($path))->toBeTrue();$xml=$zip->getFromName('xl/worksheets/sheet1.xml');expect($xml)->toContain('t="inlineStr"')->toContain('=2+2')->not->toContain('<f>');$zip->close();}finally{unlink($path);}});

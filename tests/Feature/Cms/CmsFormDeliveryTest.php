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

it('deduplicates conditional staff recipients and retries only the failed recipient',function(){
 [$f,$d,$s]=deliveryFixture();$key=(string)Str::uuid();$d['fields'][]=['id'=>$key,'type'=>'select','label'=>'Reason','required'=>true,'options'=>['Sales','Support']];
 $d['notifications']['routes']=[['field'=>$key,'value'=>'Sales','email'=>'staff@example.com'],['field'=>$key,'value'=>'Sales','email'=>'sales@example.com'],['field'=>$key,'value'=>'Support','email'=>'support@example.com']];
 $s->version->update(['definition'=>app(FormDefinitionValidator::class)->validate($d)]);$s->forceFill(['answers'=>$s->answers+[$key=>'Sales']])->save();$s->refresh();
  $calls=0;Mail::shouldReceive('raw')->times(3)->andReturnUsing(function()use(&$calls){if(++$calls===1)throw new \RuntimeException('offline');return null;});
 $service=app(FormDeliveryService::class);$service->deliver($s);$this->assertDatabaseCount('cms_form_delivery_attempts',2);
 $failed=DB::table('cms_form_delivery_attempts')->where('status','failed')->first();expect($failed)->not->toBeNull();
 $service->retryStaff($s,$failed->id);$this->assertDatabaseHas('cms_form_delivery_attempts',['id'=>$failed->id,'status'=>'sent','retry_count'=>1]);
 expect(fn()=>$service->retryStaff($s,$failed->id))->toThrow(\Illuminate\Validation\ValidationException::class);
});
it('escapes submitted field values in formatted staff emails',function(){
 [,$d,$s]=deliveryFixture();$key=$d['fields'][0]['id'];$d['notifications']['html_email']=true;$d['notifications']['body']='<p><strong>Answer:</strong> {field:'.$key.'}</p>';
 $s->version->update(['definition'=>app(FormDefinitionValidator::class)->validate($d)]);$s->forceFill(['answers'=>[$key=>'<img src=x onerror=alert(1)>']])->save();$s->refresh();
 Mail::shouldReceive('send')->once()->withArgs(fn($views,$data,$callback)=>$views['html']==='emails.templated'&&str_contains($data['template']->html,'<strong>Answer:</strong>')&&str_contains($data['template']->html,'&lt;img')&&!str_contains($data['template']->html,'<img'))->andReturnNull();
 app(FormDeliveryService::class)->deliver($s);$this->assertDatabaseHas('cms_form_delivery_attempts',['cms_form_submission_id'=>$s->id,'status'=>'sent']);
});
it('rejects invalid notification routing choices',function(){[,$d]=deliveryFixture();$d['notifications']['routes']=[['field'=>$d['fields'][0]['id'],'value'=>'Sales','email'=>'staff@example.com']];expect(fn()=>app(FormDefinitionValidator::class)->validate($d))->toThrow(\Illuminate\Validation\ValidationException::class);});

it('protects the retry route and does not expose recipient identifiers',function(){
 [,, $s]=deliveryFixture();Mail::shouldReceive('raw')->once()->andThrow(new \RuntimeException('offline'));app(FormDeliveryService::class)->deliver($s);
 $id=DB::table('cms_form_delivery_attempts')->where('cms_form_submission_id',$s->id)->value('id');$url='/admin/cms-forms/submissions/'.$s->id;
 $this->seed(\Database\Seeders\PermissionSeeder::class);$u=\App\Models\User::factory()->create(['email_verified_at'=>now()]);$u->permissions()->attach(\App\Models\Permission::whereIn('name',['view_admin','view_cms_form_submissions'])->pluck('id'));
 $this->actingAs($u)->post($url.'/delivery/'.$id.'/retry')->assertForbidden();
 $this->get($url)->assertOk()->assertInertia(fn(\Inertia\Testing\AssertableInertia $p)=>$p->component('Admin/Forms/SubmissionDetail')->where('deliveryAttempts.0.can_retry',true)->missing('deliveryAttempts.0.recipient_key'));
});

it('queues staff delivery durably and retries a failed send after its due time',function(){
 [,, $s]=deliveryFixture();$service=app(FormDeliveryService::class);
  $calls=0;Mail::shouldReceive('raw')->twice()->andReturnUsing(function()use(&$calls){if(++$calls===1)throw new \RuntimeException('offline');return null;});
 $service->enqueue($s,'127.0.0.1');$this->assertDatabaseHas('cms_form_delivery_attempts',['status'=>'pending','kind'=>'staff','retry_count'=>0]);
 expect($service->processPending())->toBe(1);$this->assertDatabaseHas('cms_form_delivery_attempts',['status'=>'pending','retry_count'=>1]);
 expect($service->processPending())->toBe(0);$this->travel(6)->minutes();
 expect($service->processPending())->toBe(1);$this->assertDatabaseHas('cms_form_delivery_attempts',['status'=>'sent','retry_count'=>1]);expect($service->processPending())->toBe(0);
});
it('allows only fixed text guest acknowledgments and limits repeat recipients',function(){
 config(['cms-forms.guest_confirmations'=>true]);[,$d,$s]=deliveryFixture();$d['notifications']['staff']=[];$d['notifications']['guest_confirmation']=true;$d['availability']=['min_seconds'=>5];$d['notifications']['respondent_body']='Do not send this custom text';
 $s->version->update(['definition'=>app(FormDefinitionValidator::class)->validate($d)]);$s->refresh();$service=app(FormDeliveryService::class);
 $service->enqueue($s,'127.0.0.1');$service->enqueue($s,'127.0.0.1');$this->assertDatabaseCount('cms_form_delivery_attempts',1);
 Mail::shouldReceive('raw')->once()->withArgs(fn($body,$callback)=>str_contains($body,'ignore this message')&&!str_contains($body,'custom text'))->andReturnNull();
 expect($service->processPending())->toBe(1);$this->assertDatabaseHas('cms_form_delivery_attempts',['kind'=>'guest','status'=>'sent']);
});
it('requires minimum timing protection before enabling guest confirmation',function(){
 [,$d]=deliveryFixture();$d['notifications']['guest_confirmation']=true;
 expect(fn()=>app(FormDefinitionValidator::class)->validate($d))->toThrow(\Illuminate\Validation\ValidationException::class);
 $d['availability']=['min_seconds'=>5];expect(app(FormDefinitionValidator::class)->validate($d)['notifications']['guest_confirmation'])->toBeTrue();
});

it('persists the notification outbox with a public submission without sending mail in the request',function(){
 config(['cms-forms.background_delivery'=>true]);[$f,$d]=deliveryFixture();$key=$d['fields'][0]['id'];
 Mail::shouldReceive('raw')->never();
 $this->postJson('/cms-forms/'.$f->public_id,['revision'=>1,'answers'=>[$key=>'another@example.com']])->assertCreated();
 $this->assertDatabaseHas('cms_form_delivery_attempts',['kind'=>'staff','status'=>'pending']);
 $this->assertDatabaseCount('cms_form_delivery_attempts',1);
});

it('preserves plain text delivery and adds the installation footer',function(){
 [,, $s]=deliveryFixture();
 $footer=app(\App\Services\Communications\EmailBranding::class)->values()['footer'];
 Mail::shouldReceive('raw')->once()->withArgs(fn($body,$callback)=>str_contains($body,'Reference '.$s->id)&&str_contains($body,$footer)&&!str_contains($body,'<p>'))->andReturnNull();
 app(FormDeliveryService::class)->deliver($s);
 $this->assertDatabaseHas('cms_form_delivery_attempts',['cms_form_submission_id'=>$s->id,'status'=>'sent']);
});

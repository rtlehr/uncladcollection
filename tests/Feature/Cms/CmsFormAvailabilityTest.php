<?php
use App\Models\CmsForm;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
function availabilityForm(array $settings=[]): array {
    $id=(string)Str::uuid();
    $f=CmsForm::create(['name'=>'Availability','public_id'=>(string)Str::uuid(),'revision'=>1,'published_revision'=>1]);
    $v=$f->versions()->create(['revision'=>1,'definition'=>['title'=>'Availability','instructions'=>'','success'=>'Thanks','submit_label'=>'Send','fields'=>[['id'=>$id,'type'=>'text','label'=>'Name','required'=>true,'options'=>[]]],'availability'=>$settings]]);
    return [$f,$v,[$id=>'Example']];
}
it('enforces availability and lifetime cap on published submissions',function(){
    [$f,$v,$answers]=availabilityForm(['opens_on'=>now('UTC')->addDay()->toDateString(),'max_submissions'=>1]);$url='/cms-forms/'.$f->public_id;
    $this->getJson($url)->assertOk()->assertJsonPath('unavailable_reason','This form is not open yet.')->assertJsonMissingPath('definition.availability');
    $this->postJson($url,['revision'=>1,'answers'=>$answers])->assertStatus(423);
    $this->travel(2)->days();
    $this->postJson($url,['revision'=>1,'answers'=>$answers])->assertCreated();
    $this->postJson($url,['revision'=>1,'answers'=>$answers])->assertStatus(423);
    expect((int)$f->fresh()->accepted_submissions)->toBe(1);
    $this->assertDatabaseCount('cms_form_submissions',1);
});
it('requires a valid server timing token and verified account when configured',function(){
    [$f,$v,$answers]=availabilityForm(['min_seconds'=>3]);$url='/cms-forms/'.$f->public_id;
    $response=$this->getJson($url)->assertOk();
    $token=$response->json('completion_token');
    // JSON test requests do not automatically carry the browser session cookie.
    $sessionId=app('session.store')->getId();
    $this->withCredentials()->withCookie(config('session.cookie'),$sessionId);
    $this->postJson($url,['revision'=>1,'answers'=>$answers,'completion_token'=>$token])->assertUnprocessable();
    $this->travel(4)->seconds();
    $this->postJson($url,['revision'=>1,'answers'=>$answers,'completion_token'=>$token])->assertCreated();
    [$restricted,$rv,$ra]=availabilityForm(['verified_only'=>true]);
    $this->postJson('/cms-forms/'.$restricted->public_id,['revision'=>1,'answers'=>$ra])->assertStatus(423);
});
it('validates date ranges and destructive retention settings',function(){
    [$f,$v]=availabilityForm();$d=$v->definition;
    $d['availability']=['opens_on'=>'2026-12-02','closes_on'=>'2026-12-01'];
    expect(fn()=>app(\App\Services\Cms\FormDefinitionValidator::class)->validate($d))->toThrow(\Illuminate\Validation\ValidationException::class);
    $d['availability']=['retention_days'=>1];
    expect(fn()=>app(\App\Services\Cms\FormDefinitionValidator::class)->validate($d))->toThrow(\Illuminate\Validation\ValidationException::class);
});
it('previews retention and removes only eligible archived submissions and attachments',function(){
    Storage::fake('cms-form-attachments');
    [$f,$v]=availabilityForm(['retention_days'=>30]);
    $f->forceFill(['accepted_submissions'=>2])->save();
    $old=now()->subDays(40);
    $base=['cms_form_version_id'=>$v->id,'answers'=>'{}','created_at'=>$old,'updated_at'=>$old];
    $id=DB::table('cms_form_submissions')->insertGetId($base+['status'=>'archived']);
    DB::table('cms_form_submissions')->insert($base+['status'=>'new']);
    $path=$id.'/test';Storage::disk('cms-form-attachments')->put($path,'example');
    DB::table('cms_form_attachments')->insert(['cms_form_submission_id'=>$id,'field_id'=>(string)Str::uuid(),'name'=>'test.pdf','path'=>$path,'size'=>7,'mime'=>'application/pdf','created_at'=>$old,'updated_at'=>$old]);
    $service=app(\App\Services\Cms\FormRetention::class);
    expect($service->run())->toBe(['eligible'=>1,'deleted'=>0,'failed'=>0]);
    Storage::disk('cms-form-attachments')->assertExists($path);
    expect($service->run(true))->toBe(['eligible'=>1,'deleted'=>1,'failed'=>0]);
    Storage::disk('cms-form-attachments')->assertMissing($path);
    $this->assertDatabaseCount('cms_form_submissions',1);
    $this->assertDatabaseCount('cms_form_attachments',0);
    expect((int)$f->fresh()->accepted_submissions)->toBe(2);
});

it('uses only published availability and treats closing dates as inclusive',function(){
    [$f,$v,$answers]=availabilityForm(['closes_on'=>now('UTC')->toDateString()]);
    $d=$v->definition;$d['availability']=['verified_only'=>true];
    $f->versions()->create(['revision'=>2,'definition'=>$d]);$f->update(['revision'=>2]);
    $url='/cms-forms/'.$f->public_id;
    $this->getJson($url)->assertOk()->assertJsonPath('unavailable_reason',null);
    $this->postJson($url,['revision'=>1,'answers'=>$answers])->assertCreated();
    $this->travel(2)->days();
    $this->getJson($url)->assertOk()->assertJsonPath('unavailable_reason','This form is closed.');
    $this->postJson($url,['revision'=>1,'answers'=>$answers])->assertStatus(423);
});

<?php
use App\Models\CmsForm;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
function publicCmsForm(): array {
    $id=(string)Str::uuid(); $choice=(string)Str::uuid(); $consent=(string)Str::uuid();
    $form=CmsForm::create(['name'=>'Contact','public_id'=>(string)Str::uuid(),'revision'=>2,'published_revision'=>1]);
    $definition=['title'=>'Public contact','instructions'=>'','success'=>'<p>Thank you</p>','submit_label'=>'Send','fields'=>[
        ['id'=>$id,'type'=>'email','label'=>'Email','required'=>true,'options'=>[],'width'=>50],
        ['id'=>$choice,'type'=>'checkboxes','label'=>'Options','required'=>true,'options'=>['A','B']],
        ['id'=>$consent,'type'=>'consent','label'=>'Agree','required'=>true,'options'=>[]],
    ]];
    $v=$form->versions()->create(['revision'=>1,'definition'=>$definition]);
    $form->versions()->create(['revision'=>2,'definition'=>array_replace($definition,['title'=>'Private draft'])]);
    return [$form,$v,[$id=>'visitor@example.com',$choice=>['A'],$consent=>true]];
}
it('exposes only the published definition and records the exact revision',function(){
    [$f,$v,$answers]=publicCmsForm();$url='/cms-forms/'.$f->public_id;
    $this->getJson($url)->assertOk()->assertJsonPath('definition.title','Public contact')->assertJsonPath('revision',1);
    $this->postJson($url,['revision'=>1,'answers'=>$answers])->assertCreated()->assertJsonPath('success','<p>Thank you</p>');
    $this->assertDatabaseHas('cms_form_submissions',['cms_form_version_id'=>$v->id]);
    expect(json_decode(DB::table('cms_form_submissions')->first()->answers,true))->toEqual($answers);
});
it('rejects invalid and unknown answers and honeypot values',function(){
    [$f,$v,$answers]=publicCmsForm();$url='/cms-forms/'.$f->public_id;$keys=array_keys($answers);
    $this->postJson($url,['revision'=>1,'answers'=>array_replace($answers,[$keys[0]=>'bad',$keys[1]=>['invalid'],$keys[2]=>false])])->assertUnprocessable()->assertJsonValidationErrors(['answers.'.$keys[0],'answers.'.$keys[1].'.0','answers.'.$keys[2]]);
    $this->postJson($url,['revision'=>1,'answers'=>$answers+['unknown'=>'bad']])->assertUnprocessable();
    $this->postJson($url,['revision'=>1,'answers'=>$answers,'website'=>'spam'])->assertUnprocessable();
    $this->assertDatabaseCount('cms_form_submissions',0);
});
it('rejects stale revisions and blocks unpublished and archived forms',function(){
    [$f,$v,$answers]=publicCmsForm();$url='/cms-forms/'.$f->public_id;
    $this->postJson($url,['revision'=>2,'answers'=>$answers])->assertConflict();
    $f->update(['published_revision'=>null]);$this->getJson($url)->assertNotFound();
    $this->postJson($url,['revision'=>1,'answers'=>$answers])->assertNotFound();
    $f->update(['published_revision'=>1,'archived_at'=>now()]);$this->getJson($url)->assertNotFound();
    $this->assertDatabaseCount('cms_form_submissions',0);
});
it('validates responsive widths and protects the administrative catalog',function(){
    [$f,$v,$answers]=publicCmsForm();$d=$v->definition;
    $d['fields'][0]['tablet_width']=67;$d['fields'][0]['mobile_width']=100;
    expect(app(\App\Services\Cms\FormDefinitionValidator::class)->validate($d)['fields'][0]['tablet_width'])->toBe(67);
    $d['fields'][0]['width']=101;
    expect(fn()=>app(\App\Services\Cms\FormDefinitionValidator::class)->validate($d))->toThrow(\Illuminate\Validation\ValidationException::class);
    $this->getJson('/cms-forms/catalog')->assertUnauthorized();
});
it('enforces conditional visibility and length on the published definition',function(){
    [$f,$v,$answers]=publicCmsForm(); $d=$v->definition;
    $source=(string)Str::uuid(); $target=(string)Str::uuid();
    $d['fields'][]=['id'=>$source,'type'=>'select','label'=>'Reason','required'=>true,'options'=>['A','B']];
    $d['fields'][]=['id'=>$target,'type'=>'text','label'=>'Details','required'=>true,'options'=>[],'condition'=>['field'=>$source,'value'=>'B'],'min_length'=>3,'max_length'=>10];
    $d=app(\App\Services\Cms\FormDefinitionValidator::class)->validate($d);
    $v->update(['definition'=>$d]); $url='/cms-forms/'.$f->public_id;
    $this->postJson($url,['revision'=>1,'answers'=>$answers+[$source=>'B',$target=>'x']])->assertUnprocessable()->assertJsonValidationErrors('answers.'.$target);
    $this->postJson($url,['revision'=>1,'answers'=>$answers+[$source=>'B']])->assertUnprocessable()->assertJsonValidationErrors('answers.'.$target);
    $this->postJson($url,['revision'=>1,'answers'=>$answers+[$source=>'A',$target=>'hidden']])->assertCreated();
    expect(json_decode(DB::table('cms_form_submissions')->first()->answers,true))->not->toHaveKey($target);
    $this->postJson($url,['revision'=>1,'answers'=>$answers+[$source=>'B',$target=>'valid']])->assertCreated();
});
it('rejects invalid conditional references and reversed numeric limits',function(){
    [$f,$v,$answers]=publicCmsForm(); $d=$v->definition;
    $d['fields'][0]['condition']=['field'=>$d['fields'][1]['id'],'value'=>'A'];
    expect(fn()=>app(\App\Services\Cms\FormDefinitionValidator::class)->validate($d))->toThrow(\Illuminate\Validation\ValidationException::class);
    unset($d['fields'][0]['condition']); $d['fields'][0]['type']='number'; $d['fields'][0]['min_value']=10; $d['fields'][0]['max_value']=2;
    expect(fn()=>app(\App\Services\Cms\FormDefinitionValidator::class)->validate($d))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('rejects zero as a populated honeypot rather than treating it as empty', function () {
    [$form,$version,$answers]=publicCmsForm();
    $this->postJson('/cms-forms/'.$form->public_id,['revision'=>1,'answers'=>$answers,'website'=>'0'])->assertUnprocessable()->assertJsonValidationErrors('website');
    $this->assertDatabaseCount('cms_form_submissions',0);
});

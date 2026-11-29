<?php
use App\Models\CmsForm;
use App\Models\User;
use App\Models\Role;
use App\Services\Cms\FormDefinitionValidator;
use App\Services\MarketplaceFeatureService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
function cmsFormsAdmin(): User {
    test()->seed(PermissionSeeder::class);test()->seed(RoleSeeder::class);
    $u=User::factory()->create(['email_verified_at'=>now()]);$u->roles()->attach(Role::where('name','admin')->firstOrFail()->id);return $u;
}
function cmsFormsDefinition(): array {
    return ['title'=>'Contact','instructions'=>'<p>Welcome</p>','success'=>'Thanks','submit_label'=>'Send','fields'=>[['id'=>(string)Str::uuid(),'type'=>'email','label'=>'Email','required'=>true,'options'=>[]]]];
}
it('keeps published form revisions separate from saved drafts',function(){
    $this->actingAs(cmsFormsAdmin())->post('/admin/cms-forms',['name'=>'Contact'])->assertRedirect();
    $f=CmsForm::latest('id')->firstOrFail();$url='/admin/cms-forms/'.$f->id;$d=cmsFormsDefinition();
    $this->put($url,['revision'=>1,'definition'=>$d])->assertSessionHasNoErrors();
    $this->post($url.'/publication',['revision'=>2,'action'=>'publish'])->assertSessionHasNoErrors();
    $d['title']='New title';$this->put($url,['revision'=>2,'definition'=>$d])->assertSessionHasNoErrors();
    expect($f->fresh()->published_revision)->toBe(2)->and($f->fresh()->revision)->toBe(3)->and($f->versions()->where('revision',2)->first()->definition['title'])->toBe('Contact');
    $this->put($url,['revision'=>2,'definition'=>$d])->assertSessionHasErrors('revision');
});
it('validates field types and choices and sanitizes instructions',function(){
    $v=app(FormDefinitionValidator::class);$d=cmsFormsDefinition();$d['instructions']='<p>Safe</p><script>alert(1)</script><img src="/storage/a.jpg" alt="a">';
    $result=$v->validate($d);expect($result['instructions'])->not->toContain('<script')->toContain('/storage/a.jpg');
    $d['fields'][0]['type']='select';expect(fn()=>$v->validate($d))->toThrow(ValidationException::class);
});
it('protects form management and publication and respects feature disabling',function(){
    $admin=cmsFormsAdmin();$this->actingAs($admin)->post('/admin/cms-forms',['name'=>'Protected'])->assertRedirect();$f=CmsForm::latest('id')->firstOrFail();
    $u=User::factory()->create(['email_verified_at'=>now()]);$u->permissions()->attach(\App\Models\Permission::whereIn('name',['view_admin','manage_cms_forms'])->pluck('id'));
    $this->actingAs($u)->post('/admin/cms-forms/'.$f->id.'/publication',['revision'=>1,'action'=>'publish'])->assertForbidden();
    $this->actingAs($admin);app(MarketplaceFeatureService::class)->update('forms',false,$admin->id);$this->get('/admin/cms-forms')->assertNotFound();
});
it('duplicates and archives definitions without deleting revisions',function(){
    $this->actingAs(cmsFormsAdmin())->post('/admin/cms-forms',['name'=>'Original'])->assertRedirect();$f=CmsForm::latest('id')->firstOrFail();$url='/admin/cms-forms/'.$f->id;$d=cmsFormsDefinition();
    $this->put($url,['revision'=>1,'definition'=>$d])->assertSessionHasNoErrors();$this->post($url.'/duplicate')->assertRedirect();$copy=CmsForm::latest('id')->firstOrFail();
    expect($copy->id)->not->toBe($f->id)->and($copy->versions()->first()->definition['fields'][0]['id'])->not->toBe($d['fields'][0]['id']);
    $this->post($url.'/publication',['revision'=>2,'action'=>'archive'])->assertSessionHasNoErrors();expect($f->fresh()->archived_at)->not->toBeNull()->and($f->versions()->count())->toBe(2);
});

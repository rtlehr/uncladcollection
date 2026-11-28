<?php
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Str;
function cmsTemplateAdmin(): User {
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user=User::factory()->create(['email_verified_at'=>now()]);
    $user->roles()->attach(Role::where('name','admin')->firstOrFail()->id);
    return $user;
}
function cmsTemplatePayload(): array {
    return ['name'=>'Example','scope'=>'page','description'=>'Reusable page','layout'=>['schema_version'=>1,'sections'=>[['id'=>(string)Str::uuid(),'columns'=>[['id'=>(string)Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string)Str::uuid(),'type'=>'heading','settings'=>['text'=>'Hello','level'=>2,'align'=>'left']]]]],'style'=>['backgroundColor'=>'#ff0000'],'responsive'=>['mobile'=>['style'=>['backgroundColor'=>'#0000ff']]]]]]];
}
it('stores lists updates and deletes templates with responsive styling',function(){
    $this->actingAs(cmsTemplateAdmin());
    $payload=cmsTemplatePayload();
    $created=$this->postJson(route('admin.cms-templates.store'),$payload)->assertCreated()->assertJsonPath('layout.sections.0.responsive.mobile.style.backgroundColor','#0000ff')->json();
    $this->getJson(route('admin.cms-templates.index'))->assertOk()->assertJsonPath('templates.0.name','Example');
    $payload['name']='Updated';
    $this->putJson(route('admin.cms-templates.update',$created['id']),$payload)->assertOk()->assertJsonPath('name','Updated');
    $this->deleteJson(route('admin.cms-templates.destroy',$created['id']))->assertOk();
    $this->assertDatabaseCount('cms_templates',0);
});
it('validates scope duplicate names and layout integrity',function(){
    $this->actingAs(cmsTemplateAdmin());
    $payload=cmsTemplatePayload();$payload['scope']='section';
    $this->postJson(route('admin.cms-templates.store'),$payload)->assertCreated();
    $this->postJson(route('admin.cms-templates.store'),$payload)->assertUnprocessable()->assertJsonValidationErrors('name');
    $payload['name']='Invalid';$payload['layout']['sections']=[];
    $this->postJson(route('admin.cms-templates.store'),$payload)->assertUnprocessable()->assertJsonValidationErrors('layout.sections');
    $payload=cmsTemplatePayload();$payload['layout']['sections'][0]['columns'][0]['width']=90;
    $this->postJson(route('admin.cms-templates.store'),$payload)->assertUnprocessable();
    $this->assertDatabaseCount('cms_templates',1);
});
it('requires CMS management permissions',function(){
    $created=$this->actingAs(cmsTemplateAdmin())->postJson(route('admin.cms-templates.store'),cmsTemplatePayload())->assertCreated()->json();
    $this->actingAs(User::factory()->create(['email_verified_at'=>now()]));
    $this->getJson(route('admin.cms-templates.index'))->assertForbidden();
    $this->postJson(route('admin.cms-templates.store'),cmsTemplatePayload())->assertForbidden();
    $this->putJson(route('admin.cms-templates.update',$created['id']),cmsTemplatePayload())->assertForbidden();
    $this->deleteJson(route('admin.cms-templates.destroy',$created['id']))->assertForbidden();
});

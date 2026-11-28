<?php
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
function cmsStylePresetAdmin(): User {
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user=User::factory()->create(['email_verified_at'=>now()]);
    $user->roles()->attach(Role::where('name','admin')->firstOrFail()->id);
    return $user;
}
function cmsStylePresetPayload(): array {
    return ['name'=>'Hero design','scope'=>'Section','design'=>['desktop'=>['backgroundColor'=>'#ff0000'],'tablet'=>['backgroundColor'=>'#0000ff'],'mobile'=>[]]];
}
it('saves lists updates and deletes independent responsive style presets',function(){
    $this->actingAs(cmsStylePresetAdmin());
    $payload=cmsStylePresetPayload();
    $created=$this->postJson(route('admin.cms-style-presets.store'),$payload)->assertCreated()->assertJsonPath('design.tablet.backgroundColor','#0000ff')->json();
    $this->getJson(route('admin.cms-style-presets.index'))->assertOk()->assertJsonPath('presets.0.name','Hero design');
    $payload['name']='Updated hero';
    $this->putJson(route('admin.cms-style-presets.update',$created['id']),$payload)->assertOk()->assertJsonPath('name','Updated hero');
    $this->deleteJson(route('admin.cms-style-presets.destroy',$created['id']))->assertOk();
    $this->assertDatabaseCount('cms_style_presets',0);
});
it('rejects duplicate names and unsafe responsive styling',function(){
    $this->actingAs(cmsStylePresetAdmin());
    $payload=cmsStylePresetPayload();
    $this->postJson(route('admin.cms-style-presets.store'),$payload)->assertCreated();
    $this->postJson(route('admin.cms-style-presets.store'),$payload)->assertUnprocessable()->assertJsonValidationErrors('name');
    $payload['name']='Invalid'; $payload['design']['mobile']=['position'=>'fixed'];
    $this->postJson(route('admin.cms-style-presets.store'),$payload)->assertUnprocessable();
    $this->assertDatabaseCount('cms_style_presets',1);
});
it('requires CMS management permissions for preset endpoints',function(){
    $admin=cmsStylePresetAdmin();
    $created=$this->actingAs($admin)->postJson(route('admin.cms-style-presets.store'),cmsStylePresetPayload())->assertCreated()->json();
    $this->actingAs(User::factory()->create(['email_verified_at'=>now()]));
    $this->getJson(route('admin.cms-style-presets.index'))->assertForbidden();
    $this->postJson(route('admin.cms-style-presets.store'),cmsStylePresetPayload())->assertForbidden();
    $this->putJson(route('admin.cms-style-presets.update',$created['id']),cmsStylePresetPayload())->assertForbidden();
    $this->deleteJson(route('admin.cms-style-presets.destroy',$created['id']))->assertForbidden();
});

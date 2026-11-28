<?php

use App\Models\Role;
use App\Models\User;
use App\Services\Cms\FooterStarterTemplates;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;

function cmsTransferAdmin(): User {
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create(['email_verified_at'=>now()]);
    $user->roles()->attach(Role::where('name','admin')->firstOrFail()->id);
    return $user;
}
function cmsTransferStyle(): array {
    return ['name'=>'Portable style','scope'=>'Section','design'=>['desktop'=>['backgroundColor'=>'#123456'],'tablet'=>[],'mobile'=>['fontSize'=>18]]];
}
it('round trips a shared style as an independent copy without overwriting', function () {
    $this->actingAs(cmsTransferAdmin());
    $original = $this->postJson(route('admin.cms-style-presets.store'),cmsTransferStyle())->assertCreated()->json();
    $this->postJson(route('admin.cms-style-presets.share',$original['id']))->assertOk();
    $package = $this->getJson(route('admin.cms-style-presets.export',$original['id']))->assertOk()->assertJsonPath('kind','style')->json();
    expect($package['item'])->not->toHaveKey('id')->not->toHaveKey('is_shared');
    $this->postJson(route('admin.cms-style-presets.import'),['package'=>$package])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson(route('admin.cms-style-presets.import'),['package'=>$package,'name'=>'Imported style'])->assertCreated()->assertJsonPath('is_shared',false)->assertJsonPath('design.mobile.fontSize',18);
    $this->assertDatabaseCount('cms_style_presets',2);
});
it('exports current linked styling and imports a detached template', function () {
    $this->actingAs(cmsTransferAdmin());
    $style = $this->postJson(route('admin.cms-style-presets.store'),cmsTransferStyle())->assertCreated()->json();
    $this->postJson(route('admin.cms-style-presets.share',$style['id']))->assertOk();
    $layout = app(FooterStarterTemplates::class)->all()[0]['layout'];
    $layout['sections'][0]['style_preset_id']=$style['id'];
    $original=$this->postJson(route('admin.cms-templates.store'),['name'=>'Portable page','scope'=>'page','layout'=>$layout])->assertCreated()->json();
    $package=$this->getJson(route('admin.cms-templates.export',$original['id']))->assertOk()->json();
    expect($package['item']['layout']['sections'][0])->not->toHaveKey('style_preset_id');
    $this->postJson(route('admin.cms-templates.import'),['package'=>$package,'name'=>'Imported page'])->assertCreated()->assertJsonPath('is_shared',false)->assertJsonPath('layout.sections.0.style.backgroundColor','#123456');
    $this->assertDatabaseCount('cms_templates',2);
});
it('rejects incompatible packages and unsafe imported design data', function () {
    $this->actingAs(cmsTransferAdmin());
    $package=['format'=>'cms-design','version'=>2,'kind'=>'style','item'=>cmsTransferStyle()];
    $this->postJson(route('admin.cms-style-presets.import'),['package'=>$package])->assertUnprocessable();
    $package['version']=1;
    $package['item']['design']['desktop']['position']='fixed';
    $this->postJson(route('admin.cms-style-presets.import'),['package'=>$package])->assertUnprocessable();
    $layout=app(FooterStarterTemplates::class)->all()[0]['layout'];
    $layout['sections'][0]['shared_section_id']=1;
    $package=['format'=>'cms-design','version'=>1,'kind'=>'template','item'=>['name'=>'Unsafe','scope'=>'page','layout'=>$layout]];
    $this->postJson(route('admin.cms-templates.import'),['package'=>$package])->assertUnprocessable()->assertJsonValidationErrors('package');
    $this->assertDatabaseCount('cms_templates',0);
    $this->assertDatabaseCount('cms_style_presets',0);
});
it('requires CMS management permission to transfer library items', function () {
    $this->actingAs(cmsTransferAdmin());
    $style=$this->postJson(route('admin.cms-style-presets.store'),cmsTransferStyle())->assertCreated()->json();
    $this->actingAs(User::factory()->create(['email_verified_at'=>now()]));
    $this->getJson(route('admin.cms-style-presets.export',$style['id']))->assertForbidden();
    $this->postJson(route('admin.cms-style-presets.import'),[])->assertForbidden();
    $this->getJson(route('admin.cms-templates.export',1))->assertForbidden();
    $this->postJson(route('admin.cms-templates.import'),[])->assertForbidden();
});

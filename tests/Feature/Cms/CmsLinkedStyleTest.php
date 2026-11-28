<?php

use App\Models\Permission;
use App\Models\PublicPage;
use App\Models\Role;
use App\Models\User;
use App\Services\Cms\LayoutValidator;
use App\Services\Cms\LinkedStyleService;
use App\Services\Cms\PageVersionService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function cmsLinkedStyleAdmin(): User
{
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create(['email_verified_at'=>now()]);
    $user->roles()->attach(Role::where('name','admin')->firstOrFail()->id);
    return $user;
}
function cmsLinkedStylePayload(string $scope='Section'): array
{
    return ['name'=>'Shared '.$scope, 'scope'=>$scope, 'design'=>[
        'desktop'=>['backgroundColor'=>'#ff0000'], 'tablet'=>['backgroundColor'=>'#0000ff'], 'mobile'=>['fontSize'=>20],
    ]];
}
function cmsLinkedStyleLayout(?int $id, string $text='Original'): array
{
    return ['schema_version'=>1,'sections'=>[[
        'id'=>(string)Str::uuid(), ...($id===null?[]:['style_preset_id'=>$id]),
        'style'=>['backgroundColor'=>'#ff0000'],
        'responsive'=>['mobile'=>['hidden'=>true,'columns'=>'row','widths'=>[100]]],
        'columns'=>[['id'=>(string)Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string)Str::uuid(),'type'=>'heading','settings'=>['text'=>$text,'level'=>2]]]]],
    ]]];
}
function cmsEnableSharedStyle(array $payload): int
{
    $id = test()->postJson(route('admin.cms-style-presets.store'),$payload)->assertCreated()->assertJsonPath('is_shared',false)->json('id');
    test()->postJson(route('admin.cms-style-presets.share',$id))->assertOk()->assertJsonPath('is_shared',true);
    return $id;
}

it('updates published linked pages and the active homepage without exposing draft content or changing copies',function(){
    $admin=cmsLinkedStyleAdmin();
    $this->actingAs($admin)->withoutVite();
    $payload=cmsLinkedStylePayload();
    $id=cmsEnableSharedStyle($payload);
    $versions=app(PageVersionService::class);
    $page=PublicPage::factory()->create();
    $other=PublicPage::factory()->create();
    $copy=PublicPage::factory()->create();
    $draft=$versions->saveDraft($page,$admin,cmsLinkedStyleLayout($id,'Live original'),null);
    $versions->publishDraft($page,$admin,$draft->id);
    $second=$versions->saveDraft($other,$admin,cmsLinkedStyleLayout($id,'Other page'),null);
    $versions->publishDraft($other,$admin,$second->id);
    $independent=$versions->saveDraft($copy,$admin,cmsLinkedStyleLayout(null,'Independent'),null);
    $versions->publishDraft($copy,$admin,$independent->id);
    $versions->saveDraft($page,$admin,cmsLinkedStyleLayout($id,'Private draft'),$draft->id);
    $this->post(route('admin.site-settings.homepage.activate'),['public_page_id'=>$page->id,'expected_page_id'=>null])->assertRedirect();
    $payload['design']['desktop']['backgroundColor']='#00ff00';
    $payload['design']['mobile']['fontSize']=28;
    $this->putJson(route('admin.cms-style-presets.update',$id),$payload)->assertOk();
    $this->assertDatabaseHas('admin_activities',['action'=>'cms_shared_style_updated','user_id'=>$admin->id,'field_name'=>'cms_style_preset:'.$id]);
    $this->get('/')->assertOk()->assertInertia(fn(Assert $v)=>$v->component('PublicPages/Cms')
        ->where('layout.sections.0.style.backgroundColor','#00ff00')
        ->where('layout.sections.0.responsive.tablet.style.backgroundColor','#0000ff')
        ->where('layout.sections.0.responsive.mobile.style.fontSize',28)
        ->where('layout.sections.0.responsive.mobile.hidden',true)
        ->where('layout.sections.0.responsive.mobile.columns','row')
        ->where('layout.sections.0.responsive.mobile.widths',[100])
        ->where('layout.sections.0.columns.0.blocks.0.settings.text','Live original'));
    $this->get('/'.$other->slug)->assertOk()->assertInertia(fn(Assert $v)=>$v->where('layout.sections.0.style.backgroundColor','#00ff00')->where('layout.sections.0.columns.0.blocks.0.settings.text','Other page'));
    $this->get('/'.$copy->slug)->assertOk()->assertInertia(fn(Assert $v)=>$v->where('layout.sections.0.style.backgroundColor','#ff0000'));
    expect($versions->latestPublished($page)->layout['sections'][0]['style']['backgroundColor'])->toBe('#ff0000');
});

it('validates linked scope and sharing status at all three design levels',function(){
    $this->actingAs(cmsLinkedStyleAdmin());
    $unshared=$this->postJson(route('admin.cms-style-presets.store'),cmsLinkedStylePayload())->assertCreated()->json('id');
    $validator=app(LayoutValidator::class);
    expect(fn()=>$validator->validate(cmsLinkedStyleLayout($unshared)))->toThrow(ValidationException::class);
    expect(fn()=>$validator->validate(cmsLinkedStyleLayout(99999999)))->toThrow(ValidationException::class);
    $this->postJson(route('admin.cms-style-presets.share',$unshared))->assertOk();
    $columnId=cmsEnableSharedStyle(cmsLinkedStylePayload('Column'));
    $blockId=cmsEnableSharedStyle(cmsLinkedStylePayload('Block'));
    $layout=cmsLinkedStyleLayout($unshared);
    $layout['sections'][0]['columns'][0]['style_preset_id']=$columnId;
    $layout['sections'][0]['columns'][0]['blocks'][0]['style_preset_id']=$blockId;
    $resolved=$validator->validate($layout);
    expect($resolved['sections'][0]['columns'][0]['style']['backgroundColor'])->toBe('#ff0000')
        ->and($resolved['sections'][0]['columns'][0]['blocks'][0]['responsive']['tablet']['style']['backgroundColor'])->toBe('#0000ff');
    $layout['sections'][0]['columns'][0]['style_preset_id']=$blockId;
    expect(fn()=>$validator->validate($layout))->toThrow(ValidationException::class);
});

it('preserves detached styles and resolves shared styles in revision previews and templates',function(){
    $admin=cmsLinkedStyleAdmin();
    $this->actingAs($admin)->withoutVite();
    $payload=cmsLinkedStylePayload();$id=cmsEnableSharedStyle($payload);
    $versions=app(PageVersionService::class);$page=PublicPage::factory()->create();
    $draft=$versions->saveDraft($page,$admin,cmsLinkedStyleLayout($id),null);
    $template=$this->postJson(route('admin.cms-templates.store'),['name'=>'Linked layout','scope'=>'page','layout'=>$draft->layout])->assertCreated();
    $payload['design']['desktop']['backgroundColor']='#00ff00';
    $this->putJson(route('admin.cms-style-presets.update',$id),$payload)->assertOk();
    $this->get(route('admin.public-pages.builder.preview',$page).'?revision='.$draft->id)->assertOk()->assertInertia(fn(Assert $v)=>$v->where('layout.sections.0.style.backgroundColor','#00ff00'));
    $this->get(route('admin.public-pages.builder.edit',$page))->assertOk()->assertInertia(fn(Assert $v)=>$v->where('draft.layout.sections.0.style.backgroundColor','#00ff00'));
    $this->getJson(route('admin.cms-templates.index'))->assertOk()->assertJsonPath('templates.0.layout.sections.0.style.backgroundColor','#00ff00')->assertJsonPath('templates.0.layout.sections.0.style_preset_id',$id);
    $detached=app(LinkedStyleService::class)->resolve($draft->layout);
    unset($detached['sections'][0]['style_preset_id']);
    $new=$versions->saveDraft($page,$admin,$detached,$draft->id);
    $payload['design']['desktop']['backgroundColor']='#ffff00';
    $this->putJson(route('admin.cms-style-presets.update',$id),$payload)->assertOk();
    expect(app(LinkedStyleService::class)->resolve($new->layout)['sections'][0]['style']['backgroundColor'])->toBe('#00ff00');
    // Even if a database record is removed outside the supported UI, a saved page keeps its fallback.
    DB::table('cms_style_presets')->where('id',$id)->delete();
    expect(app(LinkedStyleService::class)->resolve($draft->layout)['sections'][0]['style']['backgroundColor'])->toBe('#ff0000');
});

it('requires publishing permission for shared mutations and prevents shared deletion and scope changes',function(){
    $admin=cmsLinkedStyleAdmin();$this->actingAs($admin);
    $payload=cmsLinkedStylePayload();$id=cmsEnableSharedStyle($payload);
    $this->assertDatabaseHas('admin_activities',['action'=>'cms_style_shared','user_id'=>$admin->id]);
    $this->deleteJson(route('admin.cms-style-presets.destroy',$id))->assertUnprocessable();
    $this->putJson(route('admin.cms-style-presets.update',$id),[...$payload,'scope'=>'Block'])->assertUnprocessable();
    $manager=User::factory()->create(['email_verified_at'=>now()]);
    $manager->permissions()->attach(Permission::whereIn('name',['view_admin','manage_public_pages'])->pluck('id'));
    $this->actingAs($manager)->getJson(route('admin.cms-style-presets.index'))->assertOk();
    $this->putJson(route('admin.cms-style-presets.update',$id),$payload)->assertForbidden();
    $independent=$this->postJson(route('admin.cms-style-presets.store'),[...$payload,'name'=>'Independent'])->assertCreated()->json('id');
    $this->postJson(route('admin.cms-style-presets.share',$independent))->assertForbidden();
    $this->deleteJson(route('admin.cms-style-presets.destroy',$independent))->assertOk();
    $this->assertDatabaseHas('cms_style_presets',['id'=>$id,'is_shared'=>true]);
});

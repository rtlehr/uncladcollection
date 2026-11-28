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
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function cmsSharedSectionAdmin(): User {
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user=User::factory()->create(['email_verified_at'=>now()]);
    $user->roles()->attach(Role::where('name','admin')->firstOrFail()->id);
    return $user;
}
function cmsSharedSectionPayload(string $text='Original'): array {
    return ['name'=>'Shared banner','scope'=>'section','layout'=>['schema_version'=>1,'sections'=>[[
        'id'=>(string)Str::uuid(), 'style'=>['backgroundColor'=>'#ff0000'],
        'responsive'=>['mobile'=>['style'=>['fontSize'=>20]]],
        'columns'=>[['id'=>(string)Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string)Str::uuid(),'type'=>'heading','settings'=>['text'=>$text,'level'=>2]]]]],
    ]]]];
}
function cmsSharedSectionEnable(array $payload): int {
    $id=test()->postJson(route('admin.cms-templates.store'),$payload)->assertCreated()->assertJsonPath('is_shared',false)->json('id');
    test()->postJson(route('admin.cms-templates.share',$id))->assertOk()->assertJsonPath('is_shared',true);
    return $id;
}
function cmsSharedSectionLink(array $layout,int $id): array {
    $layout['sections'][0]['shared_section_id']=$id;
    return $layout;
}

it('updates linked published pages without exposing unrelated draft changes or modifying independent copies',function(){
    $admin=cmsSharedSectionAdmin();$this->actingAs($admin)->withoutVite();
    $payload=cmsSharedSectionPayload();$id=cmsSharedSectionEnable($payload);
    $versions=app(PageVersionService::class);
    $one=PublicPage::factory()->create();$two=PublicPage::factory()->create();$copy=PublicPage::factory()->create();
    $linked=cmsSharedSectionLink($payload['layout'],$id);
    $draft=$versions->saveDraft($one,$admin,$linked,null);$versions->publishDraft($one,$admin,$draft->id);
    $d=$versions->saveDraft($two,$admin,$linked,null);$versions->publishDraft($two,$admin,$d->id);
    $d=$versions->saveDraft($copy,$admin,$payload['layout'],null);$versions->publishDraft($copy,$admin,$d->id);
    $private=$linked;$private['sections'][]=cmsSharedSectionPayload('Private draft')['layout']['sections'][0];
    $versions->saveDraft($one,$admin,$private,$draft->id);
    $payload['layout']['sections'][0]['columns'][0]['blocks'][0]['settings']['text']='Updated banner';
    $payload['layout']['sections'][0]['responsive']['mobile']['style']['fontSize']=28;
    $this->putJson(route('admin.cms-templates.update',$id),$payload)->assertOk();
    $this->assertDatabaseHas('admin_activities',['action'=>'cms_shared_section_updated','user_id'=>$admin->id]);
    foreach([$one,$two] as $page) $this->get('/'.$page->slug)->assertOk()->assertInertia(fn(Assert $v)=>$v->has('layout.sections',1)->where('layout.sections.0.columns.0.blocks.0.settings.text','Updated banner')->where('layout.sections.0.responsive.mobile.style.fontSize',28));
    $this->get('/'.$copy->slug)->assertOk()->assertInertia(fn(Assert $v)=>$v->where('layout.sections.0.columns.0.blocks.0.settings.text','Original'));
});

it('resolves repeat insertions with stable unique IDs and allows detaching',function(){
    $this->actingAs(cmsSharedSectionAdmin());$payload=cmsSharedSectionPayload();$id=cmsSharedSectionEnable($payload);
    $layout=cmsSharedSectionLink($payload['layout'],$id);
    $layout['sections'][]=cmsSharedSectionLink(cmsSharedSectionPayload()['layout'],$id)['sections'][0];
    $validator=app(LayoutValidator::class);$resolved=$validator->validate($layout);
    expect($resolved['sections'][0]['columns'][0]['id'])->not->toBe($resolved['sections'][1]['columns'][0]['id']);
    expect($resolved['sections'][0]['columns'][0]['blocks'][0]['id'])->not->toBe($resolved['sections'][1]['columns'][0]['blocks'][0]['id']);
    expect($validator->validate($resolved))->toBe($resolved);
    unset($resolved['sections'][0]['shared_section_id']);
    $payload['layout']['sections'][0]['columns'][0]['blocks'][0]['settings']['text']='New';
    $this->putJson(route('admin.cms-templates.update',$id),$payload)->assertOk();
    $after=app(LinkedStyleService::class)->resolve($resolved);
    expect($after['sections'][0]['columns'][0]['blocks'][0]['settings']['text'])->toBe('Original')
        ->and($after['sections'][1]['columns'][0]['blocks'][0]['settings']['text'])->toBe('New');
});

it('validates shared references and flattens section template copies',function(){
    $this->actingAs(cmsSharedSectionAdmin());$payload=cmsSharedSectionPayload();
    $ordinary=$this->postJson(route('admin.cms-templates.store'),$payload)->assertCreated()->json('id');
    $validator=app(LayoutValidator::class);
    expect(fn()=>$validator->validate(cmsSharedSectionLink($payload['layout'],$ordinary)))->toThrow(ValidationException::class);
    expect(fn()=>$validator->validate(cmsSharedSectionLink($payload['layout'],99999999)))->toThrow(ValidationException::class);
    $this->postJson(route('admin.cms-templates.share',$ordinary))->assertOk();
    $this->postJson(route('admin.cms-templates.store'),[...$payload,'name'=>'Copy','layout'=>cmsSharedSectionLink($payload['layout'],$ordinary)])->assertCreated()->assertJsonMissingPath('layout.sections.0.shared_section_id');
    $page=$this->postJson(route('admin.cms-templates.store'),[...$payload,'scope'=>'page'])->assertCreated()->json('id');
    $this->postJson(route('admin.cms-templates.share',$page))->assertUnprocessable();
});

it('requires publishing permission for shared mutations and protects shared templates',function(){
    $this->actingAs(cmsSharedSectionAdmin());$payload=cmsSharedSectionPayload();$id=cmsSharedSectionEnable($payload);
    $this->deleteJson(route('admin.cms-templates.destroy',$id))->assertUnprocessable();
    $this->putJson(route('admin.cms-templates.update',$id),[...$payload,'scope'=>'page'])->assertUnprocessable();
    $manager=User::factory()->create(['email_verified_at'=>now()]);
    $manager->permissions()->attach(Permission::whereIn('name',['view_admin','manage_public_pages'])->pluck('id'));
    $this->actingAs($manager)->getJson(route('admin.cms-templates.index'))->assertOk();
    $this->putJson(route('admin.cms-templates.update',$id),$payload)->assertForbidden();
    $ordinary=$this->postJson(route('admin.cms-templates.store'),[...$payload,'name'=>'Independent'])->assertCreated()->json('id');
    $this->postJson(route('admin.cms-templates.share',$ordinary))->assertForbidden();
    $this->deleteJson(route('admin.cms-templates.destroy',$ordinary))->assertOk();
});

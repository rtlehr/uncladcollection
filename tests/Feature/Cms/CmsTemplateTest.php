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

it('exposes twenty categorized page starters alongside existing footer starters', function () {
    $this->actingAs(cmsTemplateAdmin());
    $data=$this->getJson(route('admin.cms-templates.index'))->assertOk()->json();
    expect($data['pageStarters'])->toHaveCount(20);
    expect($data['footerStarters'])->toHaveCount(5);
    expect(array_unique(array_column($data['pageStarters'],'id')))->toHaveCount(20);
    expect(array_unique(array_column($data['pageStarters'],'category')))->toHaveCount(8);
    $this->assertDatabaseCount('cms_templates',0);
});

it('validates and saves every built-in page starter as an independent template', function () {
    $this->actingAs(cmsTemplateAdmin());
    $starters=app(\App\Services\Cms\PageStarterTemplates::class)->all();
    foreach ($starters as $starter) {
        $this->postJson(route('admin.cms-templates.store'),[
            'name'=>$starter['name'],'description'=>$starter['description'],'scope'=>'page','layout'=>$starter['layout'],
        ])->assertCreated()->assertJsonPath('name',$starter['name']);
    }
    $this->assertDatabaseCount('cms_templates',20);
});


it('lists thirty independent section starters without changing the page catalog', function () {
    $this->actingAs(cmsTemplateAdmin());
    $data=$this->getJson(route('admin.cms-templates.index'))->assertOk()->json();
    expect($data['sectionStarters'])->toHaveCount(30);
    expect($data['pageStarters'])->toHaveCount(20);
    expect($data['footerStarters'])->toHaveCount(5);
    expect(array_unique(array_column($data['sectionStarters'],'id')))->toHaveCount(30);
    foreach ($data['sectionStarters'] as $starter) {
        expect($starter['layout']['sections'])->toHaveCount(1);
        expect($starter['layout']['sections'][0])->not->toHaveKey('shared_section_id');
    }
    $this->assertDatabaseCount('cms_templates',0);
});

it('validates and saves every built-in section as an independent template', function () {
    $this->actingAs(cmsTemplateAdmin());
    foreach (app(\App\Services\Cms\SectionStarterTemplates::class)->all() as $starter) {
        $this->postJson(route('admin.cms-templates.store'),[
            'name'=>$starter['name'],'description'=>$starter['description'],'scope'=>'section','layout'=>$starter['layout'],
        ])->assertCreated()->assertJsonPath('scope','section');
    }
    $this->assertDatabaseCount('cms_templates',30);
});

it('organizes saved templates with categories tags and portable metadata', function () {
    $this->actingAs(cmsTemplateAdmin());
    $category=$this->postJson(route('admin.cms-templates.categories.store'),['name'=>'Marketing'])->assertOk()->json();
    $created=$this->postJson(route('admin.cms-templates.store'),[...cmsTemplatePayload(),'category_id'=>$category['id'],'tags'=>['campaign','launch']])->assertCreated()->assertJsonPath('category','Marketing')->json();
    $this->patchJson(route('admin.cms-templates.metadata',$created['id']),['name'=>'Renamed','tags'=>['campaign']])->assertOk()->assertJsonPath('name','Renamed')->assertJsonPath('tags.0','campaign')->assertJsonPath('layout.sections.0.responsive.mobile.style.backgroundColor','#0000ff');
    $this->putJson(route('admin.cms-templates.categories.update',$category['id']),['name'=>'Promotions'])->assertOk();
    $package=$this->getJson(route('admin.cms-templates.export',$created['id']))->assertOk()->assertJsonPath('item.category','Promotions')->json();
    expect($package['item'])->not->toHaveKey('category_id')->not->toHaveKey('thumbnail_media_id');
    $this->deleteJson(route('admin.cms-templates.categories.destroy',$category['id']))->assertOk();
    $this->getJson(route('admin.cms-templates.index'))->assertOk()->assertJsonPath('templates.0.category',null);
    $this->postJson(route('admin.cms-templates.import'),['package'=>$package,'name'=>'Imported marketing'])->assertCreated()->assertJsonPath('category','Promotions')->assertJsonPath('tags.0','campaign');
});

it('keeps favorites personal and counts valid template applications', function () {
    $admin=cmsTemplateAdmin();$this->actingAs($admin);
    $created=$this->postJson(route('admin.cms-templates.store'),cmsTemplatePayload())->assertCreated()->json();
    $key='saved:'.$created['id'];
    $this->postJson(route('admin.cms-templates.favorite'),['key'=>$key,'favorite'=>true])->assertOk();
    $this->postJson(route('admin.cms-templates.favorite'),['key'=>'footer:traditional','favorite'=>true])->assertOk();
    $this->postJson(route('admin.cms-templates.application'),['key'=>$key])->assertOk()->assertJsonPath('applications',1);
    $this->postJson(route('admin.cms-templates.application'),['key'=>$key])->assertOk()->assertJsonPath('applications',2);
    $this->postJson(route('admin.cms-templates.application'),['key'=>'saved:999999'])->assertUnprocessable();
    $this->getJson(route('admin.cms-templates.index'))->assertOk()->assertJsonCount(2,'favorites');
    $other=User::factory()->create(['email_verified_at'=>now()]);$other->roles()->attach(Role::where('name','admin')->firstOrFail()->id);
    $this->actingAs($other)->getJson(route('admin.cms-templates.index'))->assertOk()->assertJsonCount(0,'favorites')->assertJsonPath('usage.'.$key,2);
    $this->actingAs($admin)->deleteJson(route('admin.cms-templates.destroy',$created['id']))->assertOk();
    $this->assertDatabaseMissing('cms_template_usage',['template_key'=>$key]);
    $this->assertDatabaseMissing('cms_template_favorites',['template_key'=>$key]);
});

it('validates metadata and protects new template management endpoints', function () {
    $this->actingAs(cmsTemplateAdmin());
    $created=$this->postJson(route('admin.cms-templates.store'),cmsTemplatePayload())->assertCreated()->json();
    $this->patchJson(route('admin.cms-templates.metadata',$created['id']),['name'=>'Example','thumbnail_media_id'=>999999,'tags'=>[str_repeat('a',41)]])->assertUnprocessable()->assertJsonValidationErrors(['thumbnail_media_id','tags.0']);
    $this->actingAs(User::factory()->create(['email_verified_at'=>now()]));
    $this->get(route('admin.cms-templates.manage'))->assertForbidden();
    $this->patchJson(route('admin.cms-templates.metadata',$created['id']),['name'=>'Denied'])->assertForbidden();
    $this->postJson(route('admin.cms-templates.categories.store'),['name'=>'Denied'])->assertForbidden();
    $this->postJson(route('admin.cms-templates.favorite'),['key'=>'saved:'.$created['id'],'favorite'=>true])->assertForbidden();
    $this->postJson(route('admin.cms-templates.application'),['key'=>'saved:'.$created['id']])->assertForbidden();
});

it('uses local CMS media for thumbnails and protects shared metadata', function () {
    $admin=cmsTemplateAdmin();$this->actingAs($admin);
    $media=\Illuminate\Support\Facades\DB::table('cms_media')->insertGetId(['title'=>'Thumbnail','path'=>'cms-media/template.jpg','uploaded_by'=>$admin->id,'created_at'=>now(),'updated_at'=>now()]);
    $created=$this->postJson(route('admin.cms-templates.store'),[...cmsTemplatePayload(),'scope'=>'section','thumbnail_media_id'=>$media])->assertCreated()->assertJsonPath('thumbnail_media_id',$media)->json();
    $this->postJson(route('admin.cms-templates.share',$created['id']))->assertOk();
    $manager=User::factory()->create(['email_verified_at'=>now()]);
    $manager->permissions()->attach(\App\Models\Permission::whereIn('name',['view_admin','manage_public_pages'])->pluck('id'));
    $this->actingAs($manager)->patchJson(route('admin.cms-templates.metadata',$created['id']),['name'=>'Denied'])->assertForbidden();
    $this->actingAs($admin)->patchJson(route('admin.cms-templates.metadata',$created['id']),['name'=>'Example','thumbnail_media_id'=>null])->assertOk()->assertJsonPath('thumbnail_url',null);
    $this->assertDatabaseHas('admin_activities',['action'=>'cms_shared_section_metadata_updated','user_id'=>$admin->id]);
});


it('saves optional template metadata and a personal favorite in one creation request', function () {
    $admin=cmsTemplateAdmin(); $this->actingAs($admin);
    $category=$this->postJson(route('admin.cms-templates.categories.store'),['name'=>'Launch'])->assertOk()->json();
    $media=\Illuminate\Support\Facades\DB::table('cms_media')->insertGetId(['title'=>'Preview','path'=>'cms-media/preview.jpg','uploaded_by'=>$admin->id,'created_at'=>now(),'updated_at'=>now()]);
    $created=$this->postJson(route('admin.cms-templates.store'),[...cmsTemplatePayload(),'category_id'=>$category['id'],'tags'=>['launch'],'thumbnail_media_id'=>$media,'favorite'=>true])->assertCreated()->assertJsonPath('category','Launch')->assertJsonPath('tags.0','launch')->assertJsonPath('thumbnail_media_id',$media)->json();
    $this->assertDatabaseHas('cms_template_favorites',['user_id'=>$admin->id,'template_key'=>'saved:'.$created['id']]);
    $this->postJson(route('admin.cms-templates.store'),[...cmsTemplatePayload(),'name'=>'Invalid favorite','favorite'=>'invalid'])->assertUnprocessable()->assertJsonValidationErrors('favorite');
    $this->assertDatabaseCount('cms_templates',1);
    $this->postJson(route('admin.cms-templates.store'),[...cmsTemplatePayload(),'name'=>'No metadata'])->assertCreated();
    $this->assertDatabaseCount('cms_template_favorites',1);
});

it('lists category and thumbnail metadata without making the personal library cacheable', function () {
    $admin=cmsTemplateAdmin(); $this->actingAs($admin);
    $category=$this->postJson(route('admin.cms-templates.categories.store'),['name'=>'Catalog'])->assertOk()->json();
    $media=\Illuminate\Support\Facades\DB::table('cms_media')->insertGetId(['title'=>'Preview','path'=>'cms-media/catalog.jpg','uploaded_by'=>$admin->id,'created_at'=>now(),'updated_at'=>now()]);
    $created=$this->postJson(route('admin.cms-templates.store'),[...cmsTemplatePayload(),'category_id'=>$category['id'],'thumbnail_media_id'=>$media])->assertCreated()->json();
    $this->postJson(route('admin.cms-templates.store'),[...cmsTemplatePayload(),'name'=>'Without metadata'])->assertCreated();
    $response=$this->getJson(route('admin.cms-templates.index'))->assertOk()->assertJsonPath('templates.0.category','Catalog')->assertJsonPath('templates.0.thumbnail_url',$created['thumbnail_url'])->assertJsonPath('templates.1.category',null)->assertJsonPath('templates.1.thumbnail_url',null);
    expect($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');
});

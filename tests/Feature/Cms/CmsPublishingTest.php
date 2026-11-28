<?php

use App\Models\PublicPage;
use App\Models\Role;
use App\Models\User;
use App\Services\Cms\PageVersionService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function cmsPublishingAdmin(): User
{
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);
    return $user;
}

function cmsPublishingLayout(string $text): array
{
    return ['schema_version'=>1, 'sections'=>[['id'=>(string) Str::uuid(), 'columns'=>[['id'=>(string) Str::uuid(), 'width'=>100, 'blocks'=>[['id'=>(string) Str::uuid(), 'type'=>'heading', 'settings'=>['text'=>$text,'level'=>2]]]]]]]];
}

it('publishes only saved snapshots and leaves the root homepage unchanged', function () {
    $admin = cmsPublishingAdmin();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $first = $service->saveDraft($page, $admin, cmsPublishingLayout('First layout'), null);
    $this->withoutVite();
    $this->get('/'.$page->slug)->assertNotFound();
    $this->actingAs($admin)->post(route('admin.public-pages.builder.publish',$page), ['expected_draft_id'=>$first->id])->assertRedirect();
    $this->assertDatabaseHas('admin_activities',['subject_id'=>$page->id,'subject_type'=>PublicPage::class,'user_id'=>$admin->id,'action'=>'cms_published']);
    $second = $service->saveDraft($page,$admin,cmsPublishingLayout('Unpublished edit'),$first->id);
    $this->app['auth']->forgetGuards();
    $this->get('/'.$page->slug)->assertOk()->assertInertia(fn(Assert $view)=>$view->component('PublicPages/Cms')->where('layout.sections.0.columns.0.blocks.0.settings.text','First layout')->missing('revision'));
    $this->get('/')->assertOk()->assertInertia(fn(Assert $view)=>$view->component('Welcome'));
    $this->actingAs($admin)->post(route('admin.public-pages.builder.publish',$page), ['expected_draft_id'=>$second->id])->assertRedirect();
    $this->get('/'.$page->slug)->assertOk()->assertInertia(fn(Assert $view)=>$view->where('layout.sections.0.columns.0.blocks.0.settings.text','Unpublished edit'));
});

it('restores an earlier revision as a new draft without changing the published snapshot', function () {
    $admin = cmsPublishingAdmin();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $first = $service->saveDraft($page,$admin,cmsPublishingLayout('Original'),null);
    $second = $service->saveDraft($page,$admin,cmsPublishingLayout('New layout'),$first->id);
    $published = $service->publishDraft($page,$admin,$second->id);
    $this->withoutVite();
    $this->actingAs($admin)->get(route('admin.public-pages.builder.preview',$page).'?revision='.$first->id)->assertOk()->assertHeader('X-Robots-Tag','noindex, nofollow')->assertInertia(fn(Assert $view)=>$view->where('layout.sections.0.columns.0.blocks.0.settings.text','Original'));
    $this->post(route('admin.public-pages.builder.restore',$page),['revision_id'=>$first->id,'expected_draft_id'=>$second->id])->assertRedirect();
    expect($service->latestDraft($page,$admin)->layout)->toBe($first->layout)->and($service->latestPublished($page)->id)->toBe($published->id)->and($page->cmsVersions()->count())->toBe(4);
    $this->assertDatabaseHas('admin_activities',['subject_id'=>$page->id,'action'=>'cms_restored','user_id'=>$admin->id]);
    $this->from(route('admin.public-pages.builder.edit',$page))->post(route('admin.public-pages.builder.restore',$page),['revision_id'=>$first->id,'expected_draft_id'=>$second->id])->assertSessionHasErrors('layout');
});

it('unpublishes without deleting history and permits republication', function () {
    $admin = cmsPublishingAdmin();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page,$admin,cmsPublishingLayout('Visible'),null);
    $published = $service->publishDraft($page,$admin,$draft->id);
    $this->withoutVite();
    $this->actingAs($admin)->post(route('admin.public-pages.builder.unpublish',$page),['expected_published_id'=>$published->id])->assertRedirect();
    $this->get('/'.$page->slug)->assertNotFound();
    expect($page->cmsVersions()->count())->toBe(2);
    $this->assertDatabaseHas('admin_activities',['subject_id'=>$page->id,'action'=>'cms_unpublished','user_id'=>$admin->id]);
    $this->post(route('admin.public-pages.builder.publish',$page),['expected_draft_id'=>$draft->id])->assertRedirect();
    $this->get('/'.$page->slug)->assertOk();
});

it('restricts publishing and revision actions and preserves specialized pages', function () {
    $admin = cmsPublishingAdmin();
    $page = PublicPage::factory()->create();
    $other = PublicPage::factory()->create();
    $special = PublicPage::factory()->published()->create(['page_type'=>'faq']);
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page,$admin,cmsPublishingLayout('Private'),null);
    $foreign = $service->saveDraft($other,$admin,cmsPublishingLayout('Other page'),null);
    $specialDraft = $service->saveDraft($special,$admin,cmsPublishingLayout('Specialized'),null);
    $this->withoutVite();
    $this->actingAs($admin)->get(route('admin.public-pages.builder.preview',$page).'?revision='.$foreign->id)->assertNotFound();
    $this->post(route('admin.public-pages.builder.restore',$page),['revision_id'=>$foreign->id,'expected_draft_id'=>$draft->id])->assertNotFound();
    $this->from(route('admin.public-pages.builder.edit',$special))->post(route('admin.public-pages.builder.publish',$special),['expected_draft_id'=>$specialDraft->id])->assertSessionHasErrors('layout');
    $this->get('/'.$special->slug)->assertOk()->assertInertia(fn(Assert $view)=>$view->component('PublicPages/Show'));
    $user = User::factory()->create(['email_verified_at'=>now()]);
    $this->actingAs($user)->post(route('admin.public-pages.builder.publish',$page),['expected_draft_id'=>$draft->id])->assertForbidden();
    $this->post(route('admin.public-pages.builder.restore',$page),['revision_id'=>$draft->id,'expected_draft_id'=>$draft->id])->assertForbidden();
    $this->post(route('admin.public-pages.builder.unpublish',$page),['expected_published_id'=>1])->assertForbidden();
    $this->get(route('admin.public-pages.builder.preview',$page))->assertForbidden();
});

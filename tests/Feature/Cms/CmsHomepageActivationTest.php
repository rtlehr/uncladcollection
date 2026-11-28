<?php

use App\Models\PublicPage;
use App\Models\Role;
use App\Models\User;
use App\Services\Cms\PageVersionService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function cmsHomeActivationAdmin(): User
{
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);
    return $user;
}

function cmsHomeActivationLayout(string $text): array
{
    return ['schema_version'=>1, 'sections'=>[['id'=>(string) Str::uuid(), 'columns'=>[['id'=>(string) Str::uuid(), 'width'=>100, 'blocks'=>[['id'=>(string) Str::uuid(), 'type'=>'heading', 'settings'=>['text'=>$text,'level'=>2]]]]]]]];
}

it('activates a published CMS homepage and restores the original without changing pages', function () {
    $admin = cmsHomeActivationAdmin();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page, $admin, cmsHomeActivationLayout('Homepage original'), null);
    $service->publishDraft($page, $admin, $draft->id);
    $this->withoutVite();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->component('Welcome'));
    $this->actingAs($admin)->post(route('admin.site-settings.homepage.activate'), ['public_page_id'=>$page->id, 'expected_page_id'=>null])->assertRedirect(route('admin.site-settings.index'));
    $this->assertDatabaseHas('admin_activities', ['action'=>'cms_homepage_changed', 'user_id'=>$admin->id, 'new_value'=>(string)$page->id]);
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->component('PublicPages/Cms')->where('layout.sections.0.columns.0.blocks.0.settings.text','Homepage original')->where('canonicalUrl',route('home')));
    $this->get('/'.$page->slug)->assertOk()->assertInertia(fn (Assert $view) => $view->where('canonicalUrl',route('home')));
    $this->post(route('admin.site-settings.homepage.activate'), ['public_page_id'=>null, 'expected_page_id'=>$page->id])->assertRedirect();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->component('Welcome'));
    $this->get('/'.$page->slug)->assertOk();
    expect($page->cmsVersions()->count())->toBe(2);
});

it('keeps saved drafts private and updates the homepage only on publication', function () {
    $admin = cmsHomeActivationAdmin();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page, $admin, cmsHomeActivationLayout('Live'), null);
    $service->publishDraft($page, $admin, $draft->id);
    $this->withoutVite();
    $this->actingAs($admin)->post(route('admin.site-settings.homepage.activate'), ['public_page_id'=>$page->id, 'expected_page_id'=>null])->assertRedirect();
    $next = $service->saveDraft($page, $admin, cmsHomeActivationLayout('New'), $draft->id);
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->where('layout.sections.0.columns.0.blocks.0.settings.text','Live'));
    $service->publishDraft($page, $admin, $next->id);
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->where('layout.sections.0.columns.0.blocks.0.settings.text','New'));
});

it('rejects ineligible and stale selections and unauthorized changes', function () {
    $admin = cmsHomeActivationAdmin();
    $page = PublicPage::factory()->create();
    $legacy = PublicPage::factory()->published()->create();
    $special = PublicPage::factory()->published()->create(['page_type'=>'faq']);
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page, $admin, cmsHomeActivationLayout('Ready'), null);
    $url = route('admin.site-settings.homepage.activate');
    $this->actingAs($admin);
    foreach ([$page->id, $legacy->id, $special->id, 999999999] as $id) {
        $this->post($url, ['public_page_id'=>$id, 'expected_page_id'=>null])->assertSessionHasErrors('public_page_id');
    }
    $service->publishDraft($page, $admin, $draft->id);
    $this->post($url, ['public_page_id'=>$page->id, 'expected_page_id'=>null])->assertSessionHasNoErrors();
    $this->post($url, ['public_page_id'=>null, 'expected_page_id'=>null])->assertSessionHasErrors('public_page_id');
    $editor = User::factory()->create(['email_verified_at'=>now()]);
    $editor->roles()->attach(Role::where('name','editor')->firstOrFail()->id);
    $this->actingAs($editor)->post($url, ['public_page_id'=>null, 'expected_page_id'=>$page->id])->assertForbidden();
    $this->assertDatabaseHas('cms_homepage_settings', ['id'=>1, 'public_page_id'=>$page->id]);
});

it('protects the selected homepage from unpublishing and deletion and falls back if unavailable', function () {
    $admin = cmsHomeActivationAdmin();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page, $admin, cmsHomeActivationLayout('Protected'), null);
    $published = $service->publishDraft($page, $admin, $draft->id);
    $this->actingAs($admin)->post(route('admin.site-settings.homepage.activate'), ['public_page_id'=>$page->id, 'expected_page_id'=>null])->assertRedirect();
    $this->post(route('admin.public-pages.builder.unpublish',$page), ['expected_published_id'=>$published->id])->assertSessionHasErrors('layout');
    $this->delete(route('admin.public-pages.destroy',$page))->assertSessionHasErrors('homepage');
    expect($page->fresh()->isPublished())->toBeTrue();
    $this->withoutVite();
    // Simulate an out-of-band change; never expose a private page on the root URL.
    DB::table('public_pages')->where('id',$page->id)->update(['is_active'=>false]);
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->component('Welcome'));
    $this->post(route('admin.site-settings.homepage.activate'), ['public_page_id'=>null, 'expected_page_id'=>$page->id])->assertRedirect();
    $this->delete(route('admin.public-pages.destroy',$page))->assertRedirect();
    $this->assertSoftDeleted('public_pages',['id'=>$page->id]);
});

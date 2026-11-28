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

function cmsFooterActivationAdmin(): User
{
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);
    return $user;
}

function cmsFooterActivationLayout(string $text): array
{
    return ['schema_version'=>1, 'sections'=>[['id'=>(string) Str::uuid(), 'columns'=>[['id'=>(string) Str::uuid(), 'width'=>100, 'blocks'=>[['id'=>(string) Str::uuid(), 'type'=>'heading', 'settings'=>['text'=>$text,'level'=>2]]]]]]]];
}

it('activates a published footer and keeps drafts private until publication', function () {
    $admin = cmsFooterActivationAdmin();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page, $admin, cmsFooterActivationLayout('Live footer'), null);
    $service->publishDraft($page, $admin, $draft->id);
    $this->withoutVite();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->where('cms_footer', null));
    $this->actingAs($admin)->post(route('admin.site-settings.footer.activate'), ['public_page_id'=>$page->id, 'expected_page_id'=>null])->assertRedirect();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->where('cms_footer.layout.sections.0.columns.0.blocks.0.settings.text','Live footer'));
    $next = $service->saveDraft($page, $admin, cmsFooterActivationLayout('New footer'), $draft->id);
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->where('cms_footer.layout.sections.0.columns.0.blocks.0.settings.text','Live footer'));
    $service->publishDraft($page, $admin, $next->id);
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->where('cms_footer.layout.sections.0.columns.0.blocks.0.settings.text','New footer'));
    $this->post(route('admin.site-settings.footer.activate'), ['public_page_id'=>null, 'expected_page_id'=>$page->id])->assertRedirect();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->where('cms_footer', null));
});

it('protects the active footer and rejects stale selections', function () {
    $admin = cmsFooterActivationAdmin();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page, $admin, cmsFooterActivationLayout('Footer'), null);
    $url = route('admin.site-settings.footer.activate');
    $this->actingAs($admin)->post($url, ['public_page_id'=>$page->id, 'expected_page_id'=>null])->assertSessionHasErrors('public_page_id');
    $published = $service->publishDraft($page, $admin, $draft->id);
    $this->post($url, ['public_page_id'=>$page->id, 'expected_page_id'=>null])->assertSessionHasNoErrors();
    $this->post($url, ['public_page_id'=>null, 'expected_page_id'=>null])->assertSessionHasErrors('public_page_id');
    $this->post(route('admin.public-pages.builder.unpublish',$page), ['expected_published_id'=>$published->id])->assertSessionHasErrors('layout');
    $this->delete(route('admin.public-pages.destroy',$page))->assertSessionHasErrors('footer');
    expect($page->fresh()->isPublished())->toBeTrue();
});

it('requires site settings and page publishing permissions to activate a footer', function () {
    $admin = cmsFooterActivationAdmin();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page, $admin, cmsFooterActivationLayout('Footer'), null);
    $service->publishDraft($page, $admin, $draft->id);
    $editor = User::factory()->create(['email_verified_at'=>now()]);
    $editor->roles()->attach(Role::where('name','editor')->firstOrFail()->id);
    $this->actingAs($editor)->post(route('admin.site-settings.footer.activate'), ['public_page_id'=>$page->id, 'expected_page_id'=>null])->assertForbidden();
    $this->assertDatabaseHas('cms_footer_settings', ['id'=>1, 'public_page_id'=>null]);
});

it('falls back when a selected footer is no longer published', function () {
    $admin = cmsFooterActivationAdmin();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page, $admin, cmsFooterActivationLayout('Footer'), null);
    $service->publishDraft($page, $admin, $draft->id);
    $this->actingAs($admin)->post(route('admin.site-settings.footer.activate'), ['public_page_id'=>$page->id, 'expected_page_id'=>null])->assertSessionHasNoErrors();
    DB::table('public_pages')->where('id',$page->id)->update(['is_active'=>false]);
    $this->withoutVite();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $view) => $view->where('cms_footer', null));
});

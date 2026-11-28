<?php

use App\Models\PublicPage;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\Cms\HomepageImportService;
use App\Services\SiteSettingService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

function cmsHomepageAdmin(): User
{
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create(['email_verified_at'=>now()]);
    $user->roles()->attach(Role::where('name','admin')->firstOrFail()->id);
    return $user;
}

it('imports homepage settings into independent unpublished drafts without changing the live homepage', function () {
    $admin=cmsHomepageAdmin();
    SiteSetting::updateOrCreate(['group_name'=>'homepage','setting_key'=>'hero_title'], ['setting_value'=>'My original homepage','setting_type'=>'text','is_public'=>true]);
    app(SiteSettingService::class)->clearCache();
    $this->withoutVite();
    $this->actingAs($admin)->post(route('admin.public-pages.import-homepage'))->assertRedirect();
    $page=PublicPage::where('slug','like','homepage-redesign-%')->sole();
    $draft=$page->cmsVersions()->sole();
    expect($page->status)->toBe('draft')->and($page->is_active)->toBeFalse()->and($draft->state)->toBe('draft');
    expect($draft->layout['sections'][0]['columns'][0]['blocks'][0]['settings']['title'])->toBe('My original homepage');
    $this->get('/')->assertOk()->assertInertia(fn(Assert $view)=>$view->component('Welcome'));
    $this->post(route('admin.public-pages.import-homepage'))->assertRedirect();
    expect(PublicPage::where('slug','like','homepage-redesign-%')->count())->toBe(2);
    expect($page->cmsVersions()->count())->toBe(1);
});

it('preserves supported section order and omits hidden sections', function () {
    $layout=app(HomepageImportService::class)->layout(['homepage'=>[
        'show_hero'=>false,'show_advertisement'=>false,'show_statistics'=>false,'show_about'=>true,'show_latest_articles'=>true,'show_featured_collections'=>false,
        'show_discovery'=>false,'show_cta'=>false,'section_order'=>['articles','about'],
        'articles_title'=>'First section','why_title'=>'Second section',
    ]]);
    $types=collect($layout['sections'])->flatMap(fn($s)=>collect($s['columns'])->flatMap(fn($c)=>$c['blocks']))->pluck('type');
    expect($types->contains('hero'))->toBeFalse()->and($types->contains('featured_collections'))->toBeFalse();
    expect($layout['sections'][0]['columns'][0]['blocks'][1]['settings']['text'])->toBe('First section');
    expect($layout['sections'][1]['columns'][0]['blocks'][1]['settings']['text'])->toBe('Second section');
    app(\App\Services\Cms\LayoutValidator::class)->validate($layout);
});

it('restricts homepage imports and private draft previews to authorized administrators', function () {
    $admin=cmsHomepageAdmin();
    $page=app(HomepageImportService::class)->create($admin);
    $url=route('admin.public-pages.builder.preview',$page);
    $this->withoutVite();
    $this->actingAs($admin)->get($url)->assertOk()->assertHeader('X-Robots-Tag','noindex, nofollow')->assertInertia(fn(Assert $view)=>$view->component('Admin/PublicPages/Preview')->has('layout.sections'));
    $this->actingAs(User::factory()->create(['email_verified_at'=>now()]))->get($url)->assertForbidden();
    $this->post(route('admin.public-pages.import-homepage'))->assertForbidden();
    $this->get('/'.$page->slug)->assertNotFound();
});

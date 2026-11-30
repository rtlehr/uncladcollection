<?php

use App\Models\PublicPage;
use App\Models\SiteSetting;
use App\Services\SiteSettingService;
use Database\Seeders\PublicPageSeeder;
use Database\Seeders\SiteSettingSeeder;
use Inertia\Testing\AssertableInertia as Assert;

it('separates platform identity from installation branding and reads the saved SEO settings', function () {
    config(['app.name' => 'Installation fallback']);
    $this->seed(SiteSettingSeeder::class);
    foreach ([
        'general.site_name' => 'Example Retail',
        'seo.default_meta_title' => 'Example Retail SEO',
        'seo.default_meta_description' => 'Example description',
    ] as $key => $value) {
        [$group, $setting] = explode('.', $key, 2);
        SiteSetting::where('group_name', $group)->where('setting_key', $setting)->update(['setting_value' => $value]);
    }
    app(SiteSettingService::class)->clearCache();
    $this->withoutVite();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('platform_name', 'The Mercantile')
        ->where('site.name', 'Example Retail')
        ->where('seo.site_name', 'Example Retail')
        ->where('seo.default_title', 'Example Retail SEO')
        ->where('seo.default_description', 'Example description'));
});

it('seeds neutral starter pages without overwriting existing installation content', function () {
    $this->seed(PublicPageSeeder::class);
    $page = PublicPage::where('slug', 'about-us')->firstOrFail();
    expect($page->introduction)->toBe('Learn more about our website.');
    $page->update(['introduction' => 'Our custom introduction']);
    $this->seed(PublicPageSeeder::class);
    expect($page->fresh()->introduction)->toBe('Our custom introduction');
});

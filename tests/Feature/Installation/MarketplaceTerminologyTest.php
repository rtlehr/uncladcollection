<?php

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\Role;
use App\Services\SiteSettingService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

it('provides neutral terminology defaults', function () {
    $this->withoutVite();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('site.terminology.marketplace_name', 'Marketplace')
        ->where('site.terminology.item_plural', 'Assets'));
});

it('updates public terminology and rejects invalid labels', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);
    $setting = SiteSetting::where('group_name', 'terminology')->where('setting_key', 'marketplace_name')->firstOrFail();
    $this->withoutVite();
    $this->actingAs($admin)->post('/admin/site-settings', ['settings' => [['id' => $setting->id, 'setting_value' => 'Store']]])->assertRedirect();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('site.terminology.marketplace_name', 'Store'));
    $this->post('/admin/site-settings', ['settings' => [['id' => $setting->id, 'setting_value' => str_repeat('x', 81)]]])->assertSessionHasErrors('settings.0.setting_value');
    expect($setting->fresh()->setting_value)->toBe('Store');
});

it('falls back for empty terminology and keeps administration protected', function () {
    $setting = SiteSetting::where('group_name', 'terminology')->where('setting_key', 'blog_name')->firstOrFail();
    $setting->update(['setting_value' => null]);
    app(SiteSettingService::class)->clearCache();
    $this->withoutVite();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('site.terminology.blog_name', 'Stories'));
    $this->actingAs(User::factory()->create(['email_verified_at' => now()]))->post('/admin/site-settings', ['settings' => [['id' => $setting->id, 'setting_value' => 'News']]])->assertForbidden();
});

<?php

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\Role;
use App\Services\SiteSettingService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

it('falls back to a full logo when the horizontal logo is empty', function () {
    foreach (['logo_horizontal' => '', 'logo_full' => '/storage/example.png'] as $key => $value) {
        SiteSetting::updateOrCreate(['group_name' => 'branding', 'setting_key' => $key], ['setting_value' => $value, 'setting_type' => 'image', 'is_public' => true]);
    }
    app(SiteSettingService::class)->clearCache();
    $this->withoutVite();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->where('site.logo_url', '/storage/example.png'));
});

it('validates brand colors before saving', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);
    $setting = SiteSetting::updateOrCreate(['group_name' => 'branding', 'setting_key' => 'primary_color'], ['setting_value' => '#123456', 'setting_type' => 'color', 'is_public' => true]);
    $this->actingAs($admin)->post('/admin/site-settings', ['settings' => [['id' => $setting->id, 'setting_value' => 'invalid']]])->assertSessionHasErrors('settings.0.setting_value');
    expect($setting->fresh()->setting_value)->toBe('#123456');
    $this->post('/admin/site-settings', ['settings' => [['id' => $setting->id, 'setting_value' => '#abcdef']]])->assertRedirect();
    expect($setting->fresh()->setting_value)->toBe('#abcdef');
});

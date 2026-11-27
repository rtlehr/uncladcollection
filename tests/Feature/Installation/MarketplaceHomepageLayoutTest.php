<?php

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;

it('shares default homepage order and visibility', function () {
    $this->withoutVite();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('siteSettings.homepage.section_order', ['statistics', 'about', 'collections', 'discovery', 'articles', 'cta'])
        ->where('siteSettings.homepage.show_hero', true));
});

it('saves homepage order and visibility and rejects invalid order', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(RoleSeeder::class);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);
    $setting = SiteSetting::where('group_name', 'homepage')->where('setting_key', 'section_order')->firstOrFail();
    $hero = SiteSetting::where('group_name', 'homepage')->where('setting_key', 'show_hero')->firstOrFail();
    $order = ['cta', 'about', 'articles', 'collections', 'discovery', 'statistics'];
    $this->withoutVite();
    $this->actingAs($admin)->post('/admin/site-settings', ['settings' => [
        ['id' => $setting->id, 'setting_value' => json_encode($order)],
        ['id' => $hero->id, 'setting_value' => 'false'],
    ]])->assertRedirect();
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('siteSettings.homepage.section_order', $order)
        ->where('siteSettings.homepage.show_hero', false));
    $this->post('/admin/site-settings', ['settings' => [['id' => $setting->id, 'setting_value' => '["cta","cta"]']]])->assertSessionHasErrors('settings.0.setting_value');
    expect(json_decode($setting->fresh()->setting_value, true))->toBe($order);
});

<?php

use App\Models\Role;
use App\Models\User;
use App\Services\MarketplaceFeatureService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function cmsMediaAdmin(): User
{
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);
    return $user;
}

function cmsTestPng(string $name): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jB7sAAAAASUVORK5CYII='));
}

it('stores independent image copies and lists searchable CMS media', function () {
    Storage::fake('public');
    $admin = cmsMediaAdmin();
    $this->actingAs($admin);
    $first = $this->postJson(route('admin.cms-media.store'), ['image' => cmsTestPng('original.png'), 'title' => 'Original landscape'])->assertCreated()->json();
    $second = $this->postJson(route('admin.cms-media.store'), ['image' => cmsTestPng('edited.png'), 'title' => 'Edited landscape'])->assertCreated()->json();
    expect($first['public_url'])->not->toBe($second['public_url']);
    foreach ([$first, $second] as $image) {
        $row = \Illuminate\Support\Facades\DB::table('cms_media')->find($image['id']);
        Storage::disk('public')->assertExists($row->path);
    }
    $this->getJson(route('admin.cms-media.index', ['search' => 'Original']))->assertOk()->assertJsonCount(1, 'images')->assertJsonPath('images.0.id', $first['id']);
});

it('keeps CMS media available when optional marketplace features are disabled', function () {
    Storage::fake('public');
    $admin = cmsMediaAdmin();
    foreach (['store', 'blog', 'creative_studio'] as $feature) {
        app(MarketplaceFeatureService::class)->update($feature, false, $admin->id);
    }
    $this->actingAs($admin)->getJson(route('admin.cms-media.index'))->assertOk();
    $this->postJson(route('admin.cms-media.store'), ['image' => cmsTestPng('website.png')])->assertCreated();
    $this->getJson(route('admin.cms-media.assets'))->assertNotFound();
});

it('rejects non-images and unauthorized access to CMS media', function () {
    Storage::fake('public');
    $admin = cmsMediaAdmin();
    $this->actingAs($admin)->postJson(route('admin.cms-media.store'), ['image' => UploadedFile::fake()->createWithContent('fake.png', 'not an image')])->assertUnprocessable()->assertJsonValidationErrors('image');
    $user = User::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($user)->getJson(route('admin.cms-media.index'))->assertForbidden();
    $this->postJson(route('admin.cms-media.store'), ['image' => cmsTestPng('private.png')])->assertForbidden();
    $this->assertDatabaseCount('cms_media', 0);
});

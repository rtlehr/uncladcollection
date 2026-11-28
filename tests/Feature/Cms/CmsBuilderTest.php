<?php

use App\Models\PublicPage;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function cmsBuilderAdmin(): User
{
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);
    return $user;
}

it('opens the builder for an authorized administrator', function () {
    $admin = cmsBuilderAdmin();
    $page = PublicPage::factory()->create();
    $this->withoutVite();
    $this->actingAs($admin)->get(route('admin.public-pages.builder.edit', $page))->assertOk()
        ->assertInertia(fn (Assert $view) => $view->component('Admin/PublicPages/Builder')->where('publicPage.slug', $page->slug)->where('draft', null)->where('catalog.heading.available', true));
});

it('saves and reloads a draft without modifying the existing page', function () {
    $admin = cmsBuilderAdmin();
    $page = PublicPage::factory()->create();
    $layout = ['schema_version' => 1, 'sections' => [['id' => (string) Str::uuid(), 'columns' => [['id' => (string) Str::uuid(), 'width' => 100, 'blocks' => [['id' => (string) Str::uuid(), 'type' => 'heading', 'settings' => ['text' => 'Draft only', 'level' => 2]]]]]]]];
    $url = route('admin.public-pages.builder.edit', $page);
    $this->withoutVite();
    $this->actingAs($admin)->put($url, ['expected_draft_id' => null, 'layout' => $layout])->assertRedirect($url);
    $draft = $page->cmsVersions()->firstOrFail();
    expect($draft->layout)->toBe($layout)->and($draft->state)->toBe('draft')->and($page->fresh()->content)->toBe($page->content);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $view) => $view->where('draft.id', $draft->id)->where('draft.layout.sections.0.columns.0.blocks.0.settings.text', 'Draft only'));
    $this->from($url)->put($url, ['expected_draft_id' => null, 'layout' => $layout])->assertSessionHasErrors('layout');
    expect($page->cmsVersions()->count())->toBe(1);
});

it('rejects invalid layouts and unauthorized requests', function () {
    $admin = cmsBuilderAdmin();
    $page = PublicPage::factory()->create();
    $url = route('admin.public-pages.builder.edit', $page);
    $payload = ['expected_draft_id' => null, 'layout' => ['schema_version' => 99, 'sections' => []]];
    $this->actingAs($admin)->from($url)->put($url, $payload)->assertSessionHasErrors('layout.schema_version');
    $user = User::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($user)->get($url)->assertForbidden();
    $this->put($url, $payload)->assertForbidden();
    expect($page->cmsVersions()->count())->toBe(0);
});

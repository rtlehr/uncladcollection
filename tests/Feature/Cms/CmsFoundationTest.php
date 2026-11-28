<?php

use App\Models\PublicPage;
use App\Models\Role;
use App\Models\User;
use App\Services\Cms\BlockRegistry;
use App\Services\Cms\LayoutValidator;
use App\Services\Cms\PageVersionService;
use App\Services\MarketplaceFeatureService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function cmsFoundationAdmin(): User
{
    test()->seed(PermissionSeeder::class);
    test()->seed(RoleSeeder::class);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);
    return $admin;
}

function cmsFoundationLayout(string $text = 'Hello'): array
{
    return ['schema_version' => 1, 'sections' => [[
        'id' => (string) Str::uuid(), 'columns' => [[
            'id' => (string) Str::uuid(), 'width' => 100, 'blocks' => [[
                'id' => (string) Str::uuid(), 'type' => 'heading', 'settings' => ['text' => $text, 'level' => 2],
            ]],
        ]],
    ]]];
}

it('accepts valid structured layouts and empty pages', function () {
    $validator = app(LayoutValidator::class);
    $layout = cmsFoundationLayout();
    expect($validator->validate($layout))->toBe($layout);
    expect($validator->validate(['schema_version' => 1, 'sections' => []]))->toBe(['schema_version' => 1, 'sections' => []]);
});

it('rejects unknown block types and settings', function () {
    $validator = app(LayoutValidator::class);
    $layout = cmsFoundationLayout();
    $layout['sections'][0]['columns'][0]['blocks'][0]['type'] = 'arbitrary_html';
    expect(fn () => $validator->validate($layout))->toThrow(ValidationException::class);
    $layout = cmsFoundationLayout();
    $layout['sections'][0]['columns'][0]['blocks'][0]['settings']['script'] = 'invalid';
    expect(fn () => $validator->validate($layout))->toThrow(ValidationException::class);
});

it('rejects duplicate IDs and invalid widths', function () {
    $validator = app(LayoutValidator::class);
    $layout = cmsFoundationLayout();
    $layout['sections'][0]['columns'][0]['width'] = 90;
    expect(fn () => $validator->validate($layout))->toThrow(ValidationException::class);
    $layout = cmsFoundationLayout();
    $layout['sections'][0]['columns'][0]['id'] = $layout['sections'][0]['id'];
    expect(fn () => $validator->validate($layout))->toThrow(ValidationException::class);
});

it('preserves disabled block configurations while reporting availability', function () {
    $admin = cmsFoundationAdmin();
    $features = app(MarketplaceFeatureService::class);
    $registry = new BlockRegistry($features);
    expect($registry->available('featured_collections'))->toBeTrue();
    $features->update('store', false, $admin->id);
    expect($registry->available('featured_collections'))->toBeFalse()
        ->and($registry->available('heading'))->toBeTrue();
    $layout = cmsFoundationLayout();
    $layout['sections'][0]['columns'][0]['blocks'][0]['type'] = 'featured_collections';
    $layout['sections'][0]['columns'][0]['blocks'][0]['settings'] = ['limit' => 4];
    expect(app(LayoutValidator::class)->validate($layout))->toBe($layout);
    $features->update('store', true, $admin->id);
    expect($registry->available('featured_collections'))->toBeTrue();
});

it('keeps published snapshots separate from later drafts and legacy content', function () {
    $admin = cmsFoundationAdmin();
    $page = PublicPage::factory()->published()->create();
    $original = $page->content;
    $service = app(PageVersionService::class);
    $first = cmsFoundationLayout('First');
    $draft = $service->saveDraft($page, $admin, $first, null);
    expect($service->latestPublished($page))->toBeNull();
    $published = $service->publishDraft($page, $admin, $draft->id);
    $second = cmsFoundationLayout('Second');
    $next = $service->saveDraft($page, $admin, $second, $draft->id);
    expect($service->latestPublished($page)->layout)->toBe($first)
        ->and($service->latestDraft($page, $admin)->layout)->toBe($second)
        ->and($page->fresh()->content)->toBe($original)
        ->and($next->revision)->toBe(3);
    $service->publishDraft($page, $admin, $next->id);
    expect($published->fresh()->layout)->toBe($first)
        ->and($service->latestPublished($page)->layout)->toBe($second);
});

it('rejects stale saves and duplicate publication', function () {
    $admin = cmsFoundationAdmin();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page, $admin, cmsFoundationLayout(), null);
    expect(fn () => $service->saveDraft($page, $admin, cmsFoundationLayout(), null))->toThrow(ValidationException::class);
    $service->publishDraft($page, $admin, $draft->id);
    expect(fn () => $service->publishDraft($page, $admin, $draft->id))->toThrow(ValidationException::class);
    expect($page->cmsVersions()->count())->toBe(2);
});

it('denies unauthorized draft editing and publishing', function () {
    $admin = cmsFoundationAdmin();
    $user = User::factory()->create();
    $page = PublicPage::factory()->create();
    $service = app(PageVersionService::class);
    $draft = $service->saveDraft($page, $admin, cmsFoundationLayout(), null);
    expect(fn () => $service->latestDraft($page, $user))->toThrow(AuthorizationException::class);
    expect(fn () => $service->saveDraft($page, $user, cmsFoundationLayout(), $draft->id))->toThrow(AuthorizationException::class);
    expect(fn () => $service->publishDraft($page, $user, $draft->id))->toThrow(AuthorizationException::class);
    expect($page->cmsVersions()->count())->toBe(1);
});

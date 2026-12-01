<?php

use App\Models\AiFeatureAssignment;
use App\Models\AiProvider;
use App\Models\Permission;
use App\Models\User;
use App\Services\Ai\AiTextGateway;
use App\Services\MarketplaceFeatureService;
use App\Services\UserImpersonationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function aiSecurityActor(bool $allowed = true): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    foreach ($allowed ? ['view_admin', 'manage_ai_content'] : ['view_admin'] as $name) {
        $permission = Permission::firstOrCreate(['name' => $name], ['label' => $name, 'group_name' => 'Administration', 'description' => $name, 'is_system' => true, 'is_locked' => true]);
        $user->permissions()->attach($permission->id);
    }
    return $user;
}

function aiSecurityProvider(): AiProvider
{
    return AiProvider::create(['name' => 'Security test', 'slug' => 'security-test', 'driver' => 'openai', 'base_url' => 'https://security.example.test/v1', 'api_key' => 'private-test-secret-1234', 'default_model' => 'test-model', 'connect_timeout_seconds' => 5, 'timeout_seconds' => 30, 'retry_times' => 0, 'is_enabled' => true]);
}

it('encrypts provider credentials and excludes them from ordinary model serialization', function () {
    $provider = aiSecurityProvider();
    expect(DB::table('ai_providers')->where('id', $provider->id)->value('api_key'))->not->toBe('private-test-secret-1234');
    expect($provider->fresh()->api_key)->toBe('private-test-secret-1234');
    expect($provider->fresh()->toArray())->not->toHaveKey('api_key');
    expect($provider->maskedKey())->toEndWith('1234');
});

it('denies provider and assistance access without AI permissions', function () {
    $provider = aiSecurityProvider();
    Http::fake();
    $this->actingAs(aiSecurityActor(false));
    $this->postJson('/admin/ai-content/field-assistance', ['action' => 'rewrite', 'text' => 'Private'])->assertForbidden();
    $this->postJson('/admin/ai-content/image-field-assistance', ['action' => 'prompt', 'brief' => 'Example'])->assertForbidden();
    $this->getJson('/admin/ai-providers/'.$provider->id.'/models')->assertForbidden();
    $this->postJson('/admin/ai-providers/'.$provider->id.'/test')->assertForbidden();
    Http::assertNothingSent();
});

it('blocks provider operations during impersonation', function () {
    $provider = aiSecurityProvider();
    $admin = aiSecurityActor();
    Http::fake();
    $this->actingAs($admin)->withSession([UserImpersonationService::ORIGINAL_USER_ID => $admin->id]);
    $base = '/admin/ai-providers/'.$provider->id;
    $this->post($base.'/test')->assertRedirect();
    $this->get($base.'/models')->assertRedirect();
    $this->delete($base)->assertRedirect();
    $this->assertDatabaseHas('ai_providers', ['id' => $provider->id]);
    Http::assertNothingSent();
});

it('disables AI routes and dependencies while retaining ordinary public access and provider settings', function () {
    $admin = aiSecurityActor();
    $provider = aiSecurityProvider();
    AiFeatureAssignment::create(['feature' => 'field_assistance', 'primary_provider_id' => $provider->id]);
    app(MarketplaceFeatureService::class)->update('ai_integration', false, $admin->id);
    Http::fake();
    $this->actingAs($admin)->withoutVite();
    $this->postJson('/admin/ai-content/field-assistance', ['action' => 'rewrite', 'text' => 'Private'])->assertNotFound();
    $this->getJson('/admin/ai-providers/'.$provider->id.'/models')->assertNotFound();
    expect(fn () => app(AiTextGateway::class)->generate('field_assistance', 'Private'))->toThrow(RuntimeException::class);
    Http::assertNothingSent();
    $this->assertDatabaseCount('ai_usage_events', 0);
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('features.ai_integration', false)->where('features.ai_content_studio', false)
        ->where('features.ai_image_analysis', false)->where('features.ai_search_analysis', false));
    expect($provider->fresh()->api_key)->toBe('private-test-secret-1234');
});

it('returns safe diagnostic errors instead of upstream response contents', function () {
    $provider = aiSecurityProvider();
    Http::fake(['https://security.example.test/v1/*' => Http::response(['error' => 'private-upstream-diagnostic'], 500)]);
    Http::preventStrayRequests();
    $this->actingAs(aiSecurityActor());
    $base = '/admin/ai-providers/'.$provider->id;
    $this->postJson($base.'/test')->assertUnprocessable()->assertJsonPath('success', false)->assertDontSee('private-upstream-diagnostic');
    expect($provider->fresh()->last_test_message)->not->toContain('private-upstream-diagnostic');
    $this->getJson($base.'/models')->assertStatus(503)->assertDontSee('private-upstream-diagnostic');
});

it('rejects external image URLs before contacting a vision provider', function () {
    $provider = aiSecurityProvider();
    AiFeatureAssignment::create(['feature' => 'image_field_vision', 'primary_provider_id' => $provider->id]);
    Http::fake();
    $this->actingAs(aiSecurityActor())->postJson('/admin/ai-content/image-field-assistance', [
        'action' => 'alt', 'image_url' => 'http://127.0.0.1/private.png',
    ])->assertUnprocessable();
    Http::assertNothingSent();
});

it('allows assistance to recover after a provider error without exposing private input', function () {
    $provider = aiSecurityProvider();
    AiFeatureAssignment::create(['feature' => 'field_assistance', 'primary_provider_id' => $provider->id]);
    Http::fake(['https://security.example.test/v1/chat/completions' => Http::sequence()
        ->push(['error' => 'private-upstream-diagnostic'], 500)
        ->push(['choices' => [['message' => ['content' => 'Revised text']]], 'model' => 'test-model'])]);
    Http::preventStrayRequests();
    $this->actingAs(aiSecurityActor());
    $url = '/admin/ai-content/field-assistance';
    $payload = ['action' => 'rewrite', 'text' => 'private-source-text'];
    $this->postJson($url, $payload)->assertStatus(503)->assertDontSee('private-upstream-diagnostic')->assertDontSee('private-source-text');
    $this->postJson($url, $payload)->assertOk()->assertJsonPath('text', 'Revised text');
    $this->assertDatabaseCount('ai_usage_events', 2);
});

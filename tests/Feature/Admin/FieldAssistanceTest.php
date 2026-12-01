<?php

use App\Models\AiFeatureAssignment;
use App\Models\AiProvider;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function fieldAssistanceAdmin(bool $allowed = true): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    foreach ($allowed ? ['view_admin', 'manage_ai_content'] : ['view_admin'] as $name) {
        $permission = Permission::query()->firstOrCreate(['name' => $name], [
            'label' => $name, 'group_name' => 'Administration', 'description' => $name,
            'is_system' => true, 'is_locked' => true,
        ]);
        $user->permissions()->attach($permission->id);
    }
    return $user;
}

function assignFieldAssistanceProvider(): void
{
    $provider = AiProvider::query()->create([
        'name' => 'Test provider', 'slug' => 'field-test', 'driver' => 'openai',
        'base_url' => 'https://example.test/v1', 'default_model' => 'test-model',
        'connect_timeout_seconds' => 1, 'timeout_seconds' => 1, 'retry_times' => 0,
        'is_enabled' => true,
    ]);
    AiFeatureAssignment::query()->create(['feature' => 'field_assistance', 'primary_provider_id' => $provider->id]);
}

it('returns a proposed rewrite through the assigned provider without saving source text', function () {
    assignFieldAssistanceProvider();
    Http::fake(['https://example.test/v1/chat/completions' => Http::response([
        'choices' => [['message' => ['content' => 'Clear sample text.']]],
        'model' => 'test-model', 'usage' => ['total_tokens' => 20],
    ])]);
    Http::preventStrayRequests();
    $this->actingAs(fieldAssistanceAdmin())->postJson('/admin/ai-content/field-assistance', [
        'action' => 'rewrite', 'text' => 'Sample text', 'field' => 'Description',
    ])->assertOk()->assertJsonPath('text', 'Clear sample text.')->assertJsonPath('provider', 'field-test');
    Http::assertSent(fn ($request) => $request['model'] === 'test-model' && str_contains($request['messages'][0]['content'], 'Sample text'));
});

it('rejects invalid actions and missing instructions before contacting a provider', function () {
    Http::fake();
    $this->actingAs(fieldAssistanceAdmin())->postJson('/admin/ai-content/field-assistance', ['action' => 'arbitrary'])->assertUnprocessable()->assertJsonValidationErrors('action');
    $this->postJson('/admin/ai-content/field-assistance', ['action' => 'generate'])->assertUnprocessable()->assertJsonValidationErrors('instructions');
    Http::assertNothingSent();
});

it('requires AI permission and an explicit provider assignment', function () {
    Http::fake();
    $payload = ['action' => 'rewrite', 'text' => 'Sample text'];
    $this->actingAs(fieldAssistanceAdmin(false))->postJson('/admin/ai-content/field-assistance', $payload)->assertForbidden();
    $this->actingAs(fieldAssistanceAdmin())->postJson('/admin/ai-content/field-assistance', $payload)->assertStatus(409);
    Http::assertNothingSent();
});

it('does not expose provider error details', function () {
    assignFieldAssistanceProvider();
    Http::fake(['https://example.test/v1/chat/completions' => Http::response(['error' => 'private provider detail'], 500)]);
    Http::preventStrayRequests();
    $this->actingAs(fieldAssistanceAdmin())->postJson('/admin/ai-content/field-assistance', [
        'action' => 'rewrite', 'text' => 'Sample text',
    ])->assertStatus(503)->assertJsonPath('message', 'AI assistance is temporarily unavailable. Your original text has not changed.')->assertDontSee('private provider detail');
});

it('blocks assistance when AI integration is disabled', function () {
    assignFieldAssistanceProvider();
    \Illuminate\Support\Facades\DB::table('marketplace_features')->updateOrInsert(['feature' => 'ai_integration'], ['enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
    Http::fake();
    $this->actingAs(fieldAssistanceAdmin())->postJson('/admin/ai-content/field-assistance', [
        'action' => 'rewrite', 'text' => 'Sample text',
    ])->assertNotFound();
    Http::assertNothingSent();
});

it('shares independent assistance availability and hides unconfigured or disabled providers', function () {
    $this->actingAs(fieldAssistanceAdmin())->withoutVite();
    $check = fn ($field, $prompt) => $this->get('/')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
        ->where('ai_assistance.field_assistance', $field)
        ->where('ai_assistance.image_field_prompt', $prompt)
        ->where('ai_assistance.image_field_vision', false));
    $check(false, false);
    assignFieldAssistanceProvider();
    $check(true, false);
    $provider = AiProvider::where('slug', 'field-test')->firstOrFail();
    AiFeatureAssignment::create(['feature' => 'image_field_prompt', 'primary_provider_id' => $provider->id]);
    $check(true, true);
    AiFeatureAssignment::where('feature', 'field_assistance')->update(['primary_provider_id' => null]);
    $check(false, true);
    $provider->update(['is_enabled' => false]);
    $check(false, false);
    Http::fake();
    $this->postJson('/admin/ai-content/image-field-assistance', ['action' => 'prompt', 'brief' => 'Example'])->assertStatus(409);
    Http::assertNothingSent();
});

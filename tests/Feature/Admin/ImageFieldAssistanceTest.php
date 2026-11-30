<?php

use App\Models\AiFeatureAssignment;
use App\Models\AiProvider;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function imageAssistanceAdmin(bool $allowed = true): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    foreach ($allowed ? ['view_admin', 'manage_ai_content'] : ['view_admin'] as $name) {
        $permission = Permission::query()->firstOrCreate(['name' => $name], ['label' => $name, 'group_name' => 'Administration', 'description' => $name, 'is_system' => true, 'is_locked' => true]);
        $user->permissions()->attach($permission->id);
    }
    return $user;
}

function imageAssistanceAssign(string $feature, string $driver = 'openai'): void
{
    $provider = AiProvider::query()->create(['name' => 'Image test provider', 'slug' => 'image-test', 'driver' => $driver, 'base_url' => 'https://example.test', 'default_model' => 'test-model', 'connect_timeout_seconds' => 1, 'timeout_seconds' => 1, 'retry_times' => 0, 'is_enabled' => true]);
    AiFeatureAssignment::query()->create(['feature' => $feature, 'primary_provider_id' => $provider->id]);
}

it('generates an image prompt using the dedicated text assignment', function () {
    imageAssistanceAssign('image_field_prompt');
    Http::fake(['https://example.test/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'A bright studio product photograph.']]]])]);
    Http::preventStrayRequests();
    $this->actingAs(imageAssistanceAdmin())->postJson('/admin/ai-content/image-field-assistance', ['action' => 'prompt', 'brief' => 'A wooden bowl'])->assertOk()->assertJsonPath('text', 'A bright studio product photograph.');
    Http::assertSent(fn ($r) => str_contains($r['messages'][0]['content'], 'A wooden bowl'));
});

it('rejects external and unregistered media without contacting a provider', function () {
    imageAssistanceAssign('image_field_vision');
    Http::fake();
    $this->actingAs(imageAssistanceAdmin());
    foreach (['https://example.test/image.png', '/storage/cms-media/12345678-1234-1234-1234-123456789012.png', '/storage/../private/image.png'] as $url) {
        $this->postJson('/admin/ai-content/image-field-assistance', ['action' => 'alt', 'image_url' => $url])->assertUnprocessable();
    }
    Http::assertNothingSent();
});

it('sends registered CMS image bytes to the selected vision provider', function () {
    imageAssistanceAssign('image_field_vision', 'ollama');
    Storage::fake('public');
    $path = 'cms-media/12345678-1234-1234-1234-123456789012.png';
    $base64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a3ioAAAAASUVORK5CYII=';
    Storage::disk('public')->put($path, base64_decode($base64));
    DB::table('cms_media')->insert(['title' => 'Sample', 'path' => $path, 'created_at' => now(), 'updated_at' => now()]);
    Http::fake(['https://example.test/api/chat' => Http::response(['message' => ['content' => 'Sample image.']])]);
    Http::preventStrayRequests();
    $this->actingAs(imageAssistanceAdmin())->postJson('/admin/ai-content/image-field-assistance', ['action' => 'alt', 'image_url' => '/storage/'.$path])->assertOk()->assertJsonPath('text', 'Sample image.');
    Http::assertSent(fn ($r) => $r['messages'][0]['images'][0] === $base64);
});

it('requires AI permission and an explicit assignment', function () {
    Http::fake();
    $payload = ['action' => 'prompt', 'brief' => 'A wooden bowl'];
    $this->actingAs(imageAssistanceAdmin(false))->postJson('/admin/ai-content/image-field-assistance', $payload)->assertForbidden();
    $this->actingAs(imageAssistanceAdmin())->postJson('/admin/ai-content/image-field-assistance', $payload)->assertStatus(409);
    Http::assertNothingSent();
});

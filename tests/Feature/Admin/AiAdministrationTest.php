<?php

use App\Models\AiFeatureAssignment;
use App\Models\AiProvider;
use App\Models\Permission;
use App\Models\User;
use App\Services\Ai\AiAdministrationSettings;
use App\Services\Ai\AiTextGateway;
use App\Services\Ai\AiUsageReporting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function aiReportingProvider(string $slug): AiProvider
{
    return AiProvider::create(['name' => $slug, 'slug' => $slug, 'driver' => 'openai', 'base_url' => 'https://'.$slug.'.example.test/v1', 'default_model' => 'report-model', 'connect_timeout_seconds' => 5, 'timeout_seconds' => 30, 'retry_times' => 0, 'is_enabled' => true]);
}

function aiReportingAdmin(bool $allowed): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    foreach ($allowed ? ['view_admin', 'manage_ai_content'] : ['view_admin'] as $name) {
        $permission = Permission::firstOrCreate(['name' => $name], ['label' => $name, 'group_name' => 'Administration', 'description' => $name, 'is_system' => true, 'is_locked' => true]);
        $user->permissions()->attach($permission->id);
    }
    return $user;
}

it('records success and fallback separately without storing prompts or responses', function () {
    $primary = aiReportingProvider('report-primary');
    $fallback = aiReportingProvider('report-fallback');
    AiFeatureAssignment::create(['feature' => 'field_assistance', 'primary_provider_id' => $primary->id, 'fallback_provider_id' => $fallback->id, 'fallback_enabled' => true]);
    $settings = app(AiAdministrationSettings::class);
    $settings->save(array_replace($settings->all(), ['rates' => [['provider' => $fallback->slug, 'model' => 'report-model', 'input_usd' => 2, 'output_usd' => 4]]]));
    Http::fake([
        'https://report-primary.example.test/v1/chat/completions' => Http::response(['error' => 'private failure'], 500),
        'https://report-fallback.example.test/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => 'private response']]], 'model' => 'report-model', 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 500, 'total_tokens' => 1500]]),
    ]);
    Http::preventStrayRequests();
    expect(app(AiTextGateway::class)->generate('field_assistance', 'private prompt')['content'])->toBe('private response');
    $this->assertDatabaseCount('ai_usage_events', 2);
    $this->assertDatabaseHas('ai_usage_events', ['provider' => $primary->slug, 'succeeded' => false, 'is_fallback' => false, 'estimated_usd' => null]);
    $this->assertDatabaseHas('ai_usage_events', ['provider' => $fallback->slug, 'succeeded' => true, 'is_fallback' => true, 'total_tokens' => 1500, 'estimated_usd' => 0.004]);
    $report = app(AiUsageReporting::class)->summary();
    expect((int) $report['totals']->attempts)->toBe(2)->and((int) $report['totals']->fallbacks)->toBe(1);
    expect(json_encode($report))->not->toContain('private prompt', 'private response', 'private failure');
});

it('does not invent token counts or cost when providers omit usage', function () {
    app(AiUsageReporting::class)->record('field_assistance', 'report-provider', 'report-model', false, 20, ['content' => 'example', 'usage' => []]);
    $this->assertDatabaseHas('ai_usage_events', ['succeeded' => true, 'total_tokens' => null, 'estimated_usd' => null]);
    expect(app(AiUsageReporting::class)->summary()['totals']->estimated_usd)->toBeNull();
});

it('preserves environment defaults until authorized administrators save settings', function () {
    config(['customer-ai.customers' => true, 'customer-ai.hourly' => 6]);
    $settings = app(AiAdministrationSettings::class);
    expect($settings->all()['customers'])->toBeTrue()->and($settings->all()['hourly'])->toBe(6);
    $payload = ['customers' => false, 'guests' => false, 'support' => true, 'hourly' => 2, 'daily' => 5, 'installation_daily' => 10, 'rates' => []];
    $this->actingAs(aiReportingAdmin(false))->put('/admin/ai-providers/administration', $payload)->assertForbidden();
    $this->actingAs(aiReportingAdmin(true))->put('/admin/ai-providers/administration', $payload)->assertRedirect()->assertSessionHasNoErrors();
    expect($settings->all()['customers'])->toBeFalse()->and($settings->all()['hourly'])->toBe(2);
    $this->put('/admin/ai-providers/administration', array_replace($payload, ['hourly' => -1]))->assertSessionHasErrors('hourly');
    expect($settings->all()['hourly'])->toBe(2);
});

it('does not contact a provider when the global AI switch is disabled', function () {
    $provider = aiReportingProvider('report-disabled');
    AiFeatureAssignment::create(['feature' => 'field_assistance', 'primary_provider_id' => $provider->id]);
    DB::table('marketplace_features')->updateOrInsert(['feature' => 'ai_integration'], ['enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
    Http::fake();
    expect(fn () => app(AiTextGateway::class)->generate('field_assistance', 'example'))->toThrow(RuntimeException::class);
    Http::assertNothingSent();
    $this->assertDatabaseCount('ai_usage_events', 0);
});

it('blocks primary and fallback requests after recorded spending reaches the limit', function () {
    $primary = aiReportingProvider('budget-primary');
    $fallback = aiReportingProvider('budget-fallback');
    AiFeatureAssignment::create(['feature' => 'field_assistance', 'primary_provider_id' => $primary->id, 'fallback_provider_id' => $fallback->id, 'fallback_enabled' => true]);
    $settings = app(AiAdministrationSettings::class);
    $settings->save(array_replace($settings->all(), ['daily_budget_usd' => 1, 'rates' => [['provider' => $primary->slug, 'model' => 'report-model', 'input_usd' => 1000, 'output_usd' => 0]]]));
    app(AiUsageReporting::class)->record('field_assistance', $primary->slug, 'report-model', false, 20, ['usage' => ['input_tokens' => 1000, 'output_tokens' => 5]]);
    Http::fake();
    expect(fn () => app(AiTextGateway::class)->generate('field_assistance', 'example'))->toThrow(\App\Services\Ai\AiBudgetExceeded::class);
    Http::assertNothingSent();
    $this->assertDatabaseCount('ai_usage_events', 1);
});

it('checks calendar month limits independently of the daily total', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-15 12:00:00'));
    $settings = app(AiAdministrationSettings::class);
    $settings->save(array_replace($settings->all(), ['monthly_budget_usd' => 0.5, 'rates' => [['provider' => 'ollama', 'model' => 'test-model', 'input_usd' => 1000, 'output_usd' => 0]]]));
    $report = app(AiUsageReporting::class);
    $report->record('field_assistance', 'ollama', 'test-model', false, 1, ['usage' => ['input_tokens' => 500, 'output_tokens' => 1]]);
    DB::table('ai_usage_events')->update(['created_at' => now()->subDay()]);
    expect($report->budgetStatus()['daily']['spent'])->toBe(0.0);
    expect(fn () => $report->checkBudget())->toThrow(\App\Services\Ai\AiBudgetExceeded::class);
});

it('filters usage and exports only matching metadata to authorized administrators', function () {
    $report = app(AiUsageReporting::class);
    $report->record('asset_image_analysis', 'ollama', '=formula', false, 10, ['usage' => []]);
    $report->record('field_assistance', 'openai', 'other-model', false, 10, ['usage' => []]);
    expect((int) $report->summary(['feature' => 'asset_image_analysis'])['totals']->attempts)->toBe(1);
    $url = '/admin/ai-providers/usage/export?feature=asset_image_analysis&days=30';
    $this->actingAs(aiReportingAdmin(false))->get($url)->assertForbidden();
    $response = $this->actingAs(aiReportingAdmin(true))->get($url)->assertOk()->assertDownload('ai-usage.csv');
    expect($response->streamedContent())->toContain("'=formula", 'asset_image_analysis')->not->toContain('other-model');
});

it('prunes only expired records after explicit retention configuration', function () {
    $report = app(AiUsageReporting::class);
    $report->record('field_assistance', 'ollama', 'old', false, 10, null);
    DB::table('ai_usage_events')->update(['created_at' => now()->subDays(100)]);
    $report->record('field_assistance', 'ollama', 'recent', false, 10, null);
    expect($report->prune(true))->toBe(0);
    $settings = app(AiAdministrationSettings::class);
    $settings->save(array_replace($settings->all(), ['retention_days' => 60]));
    expect($report->prune())->toBe(1);
    $this->assertDatabaseCount('ai_usage_events', 2);
    expect($report->prune(true))->toBe(1);
    $this->assertDatabaseHas('ai_usage_events', ['model' => 'recent']);
    $this->assertDatabaseCount('ai_usage_events', 1);
});

it('tracks legacy search analysis without retaining the search phrase in usage reporting', function () {
    config(['search-intelligence.ollama.base_url' => 'https://search.example.test', 'search-intelligence.ollama.token' => 'test-token', 'search-intelligence.ollama.model' => 'search-model']);
    $term = \App\Models\SearchTerm::create(['normalized_term' => 'private phrase', 'display_term' => 'private phrase']);
    Http::fake(['https://search.example.test/api/chat' => Http::response(['message' => ['content' => json_encode(['canonical_term' => 'private phrase'])], 'prompt_eval_count' => 100, 'eval_count' => 20])]);
    app(\App\Services\SearchIntelligence\SearchTermAiService::class)->analyze($term);
    $this->assertDatabaseHas('ai_usage_events', ['feature' => 'search_term_analysis', 'provider' => 'ollama', 'model' => 'search-model', 'total_tokens' => 120, 'succeeded' => true]);
    expect(json_encode(app(AiUsageReporting::class)->summary()))->not->toContain('private phrase');
});

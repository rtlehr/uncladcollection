<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiFeatureAssignment;
use App\Models\AiProvider;
use App\Services\Ai\AiFeatureCatalog;
use App\Services\Ai\AiAdministrationSettings;
use App\Services\Ai\AiUsageReporting;
use App\Services\Ai\AiTextGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AiProviderController extends Controller
{
    public function index(Request $request): Response
    {
        $providers = AiProvider::query()->orderBy('name')->get()->map(fn (AiProvider $provider) => [
            'id' => $provider->id, 'name' => $provider->name, 'slug' => $provider->slug,
            'driver' => $provider->driver, 'base_url' => $provider->base_url,
            'api_key_masked' => $provider->maskedKey(), 'default_model' => $provider->default_model,
            'connect_timeout_seconds' => $provider->connect_timeout_seconds,
            'timeout_seconds' => $provider->timeout_seconds, 'retry_times' => $provider->retry_times,
            'streaming_enabled' => $provider->streaming_enabled, 'is_enabled' => $provider->is_enabled,
            'last_tested_at' => $provider->last_tested_at?->toIso8601String(),
            'last_test_status' => $provider->last_test_status, 'last_test_message' => match ($provider->last_test_status) {
                'success' => 'Connected', 'failed' => 'Provider connection test failed.', default => null,
            },
        ]);

        $assignments = AiFeatureAssignment::query()->get()->keyBy('feature');

        return Inertia::render('Admin/AiProviders/Index', [
            'providers' => $providers,
            'administrationSettings' => app(AiAdministrationSettings::class)->all(),
            'usageReport' => app(AiUsageReporting::class)->summary($this->usageFilters($request)),
            'usageFilters' => $this->usageFilters($request),
            'budgetStatus' => app(AiUsageReporting::class)->budgetStatus(),
            'features' => collect(AiFeatureCatalog::FEATURES)->map(fn ($label, $key) => [
                'key' => $key, 'label' => $label,
                'assignment' => optional($assignments->get($key))->only(['primary_provider_id','primary_model','fallback_provider_id','fallback_model','fallback_enabled']) ?? [],
            ])->values(),
        ]);
    }

    public function saveAdministration(Request $request, AiAdministrationSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'customers' => ['required', 'boolean'], 'guests' => ['required', 'boolean'], 'support' => ['required', 'boolean'],
            'hourly' => ['required', 'integer', 'min:0', 'max:10000'],
            'daily' => ['required', 'integer', 'min:0', 'max:100000'],
            'installation_daily' => ['required', 'integer', 'min:0', 'max:1000000'],
            'daily_budget_usd' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'monthly_budget_usd' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:1000000'],
            'retention_days' => ['sometimes', 'integer', 'in:0,32,60,90,180,365'],
            'rates' => ['present', 'array', 'max:100'],
            'rates.*' => ['array:provider,model,input_usd,output_usd'],
            'rates.*.provider' => ['required', 'string', 'max:120', function ($attribute, $value, $fail) { if (! in_array($value, ['ollama', 'openai'], true) && ! AiProvider::where('slug', $value)->exists()) $fail('Select a configured or legacy provider.'); }],
            'rates.*.model' => ['required', 'string', 'max:255'],
            'rates.*.input_usd' => ['required', 'numeric', 'min:0', 'max:100000'],
            'rates.*.output_usd' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);
        $keys = array_map(fn ($rate) => json_encode([$rate['provider'], $rate['model']]), $data['rates']);
        if (count($keys) !== count(array_unique($keys))) {
            return back()->withErrors(['rates' => 'Use only one rate per provider and model.']);
        }
        foreach (['customers', 'guests', 'support'] as $key) $data[$key] = (bool) $data[$key];
        foreach (['hourly', 'daily', 'installation_daily'] as $key) $data[$key] = (int) $data[$key];
        $settings->save(array_replace($settings->all(), $data));
        return back()->with('success', 'AI administration settings saved.');
    }

    private function usageFilters(Request $request): array
    {
        return $request->validate([
            'days' => ['sometimes', 'integer', 'in:7,30,60,90,180,365'],
            'feature' => ['nullable', 'string', 'max:100'],
            'provider' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'max:255'],
        ]);
    }

    public function exportUsage(Request $request, AiUsageReporting $reporting): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = $reporting->query($this->usageFilters($request));
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            $columns = ['id', 'created_at', 'feature', 'provider', 'model', 'is_fallback', 'succeeded', 'input_tokens', 'output_tokens', 'total_tokens', 'estimated_usd', 'duration_ms'];
            fputcsv($out, $columns, ',', '"', '');
            $query->select($columns)->chunkById(500, function ($rows) use ($out, $columns) {
                foreach ($rows as $row) {
                    $values = array_map(function ($column) use ($row) {
                        $value = $row->$column;
                        if (is_string($value) && preg_match('/^[\s\x00-\x1f]*[=+@-]/u', $value)) return "'".$value;
                        return $value;
                    }, $columns);
                    fputcsv($out, $values, ',', '"', '');
                }
            });
            fclose($out);
        }, 'ai-usage.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedProvider($request);
        $data['slug'] = Str::slug($data['slug'] ?: $data['name']);
        $data['updated_by_user_id'] = $request->user()?->id;
        AiProvider::query()->create($data);
        return back()->with('success', 'AI provider created.');
    }

    public function update(Request $request, AiProvider $aiProvider): RedirectResponse
    {
        $data = $this->validatedProvider($request, $aiProvider);
        if (blank($data['api_key'] ?? null)) unset($data['api_key']);
        $data['updated_by_user_id'] = $request->user()?->id;
        $aiProvider->update($data);
        return back()->with('success', 'AI provider updated.');
    }

    public function destroy(AiProvider $aiProvider): RedirectResponse
    {
        abort_if(AiFeatureAssignment::query()->where('primary_provider_id', $aiProvider->id)->orWhere('fallback_provider_id', $aiProvider->id)->exists(), 422, 'Remove this provider from feature assignments before deleting it.');
        $aiProvider->delete();
        return back()->with('success', 'AI provider deleted.');
    }

    public function saveAssignments(Request $request): RedirectResponse
    {
        $data = $request->validate(['assignments' => ['required','array'], 'assignments.*.feature' => ['required','in:'.implode(',', array_keys(AiFeatureCatalog::FEATURES))], 'assignments.*.primary_provider_id' => ['nullable','exists:ai_providers,id'], 'assignments.*.primary_model' => ['nullable','string','max:255'], 'assignments.*.fallback_provider_id' => ['nullable','different:assignments.*.primary_provider_id','exists:ai_providers,id'], 'assignments.*.fallback_model' => ['nullable','string','max:255'], 'assignments.*.fallback_enabled' => ['boolean']]);
        foreach ($data['assignments'] as $row) {
            if (empty($row['primary_provider_id'])) {
                AiFeatureAssignment::query()->where('feature', $row['feature'])->delete();
                continue;
            }
            AiFeatureAssignment::query()->updateOrCreate(['feature' => $row['feature']], [...$row, 'updated_by_user_id' => $request->user()?->id]);
        }
        return back()->with('success', 'AI feature assignments saved.');
    }

    public function test(AiProvider $aiProvider, AiTextGateway $gateway): JsonResponse
    {
        $result = $gateway->test($aiProvider);
        $aiProvider->update(['last_tested_at' => now(), 'last_test_status' => $result['success'] ? 'success' : 'failed', 'last_test_message' => $result['message']]);
        return response()->json($result, $result['success'] ? 200 : 422)->header('Cache-Control', 'no-store');
    }

    public function models(AiProvider $aiProvider, AiTextGateway $gateway): JsonResponse
    {
        try {
            return response()->json(['models' => $gateway->listModels($aiProvider)])->header('Cache-Control', 'no-store');
        } catch (\Throwable $exception) {
            return response()->json(['message' => 'Could not load models. Check the provider configuration.'], 503)->header('Cache-Control', 'no-store');
        }
    }

    private function validatedProvider(Request $request, ?AiProvider $provider = null): array
    {
        return $request->validate([
            'name' => ['required','string','max:120'], 'slug' => ['nullable','string','max:120','unique:ai_providers,slug,'.($provider?->id ?? 'NULL')],
            'driver' => ['required','in:ollama,venice,openai'], 'base_url' => ['required','url','max:500'],
            'api_key' => ['nullable','string','max:4000'], 'default_model' => ['nullable','string','max:255'],
            'connect_timeout_seconds' => ['required','integer','min:5','max:120'], 'timeout_seconds' => ['required','integer','min:30','max:1200'],
            'retry_times' => ['required','integer','min:0','max:10'], 'streaming_enabled' => ['boolean'], 'is_enabled' => ['boolean'],
        ]);
    }
}

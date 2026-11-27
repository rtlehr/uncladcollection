<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MarketplaceFeatureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MarketplaceFeatureController extends Controller
{
    public function index(MarketplaceFeatureService $features): Response
    {
        return Inertia::render('Admin/MarketplaceFeatures/Index', [
            'definitions' => collect($features->definitions())->map(fn ($definition) => [
                'label' => $definition['label'], 'description' => $definition['description'],
                'requires' => $definition['requires'] ?? [],
            ])->all(),
            'categories' => $features->categories(),
            'presets' => $features->availablePresets(),
            'enabled' => $features->configured(),
            'effective' => $features->all(),
        ]);
    }

    public function applyPreset(Request $request, MarketplaceFeatureService $features): RedirectResponse
    {
        $validated = $request->validate(['preset' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($features->availablePresets()))]]);
        $features->applyPreset($validated['preset'], $request->user()->id);

        return back()->with('success', 'Website preset applied. You can customize individual features.');
    }

    public function update(Request $request, string $feature, MarketplaceFeatureService $features): RedirectResponse
    {
        $validated = $request->validate(['enabled' => ['required', 'boolean']]);
        $features->update($feature, (bool) $validated['enabled'], $request->user()->id);

        return back()->with('success', 'Feature configuration updated.');
    }
}

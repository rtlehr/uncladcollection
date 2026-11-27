<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MarketplaceFeatureService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MarketplaceCustomPresetController extends Controller
{
    private function values(Request $request, MarketplaceFeatureService $features, ?int $id = null): array
    {
        $unique = Rule::unique('marketplace_custom_presets', 'label');
        if ($id !== null) $unique->ignore($id);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120', $unique],
            'description' => ['nullable', 'string', 'max:500'],
            'enabled' => ['required', 'array'],
        ]);
        $keys = array_keys($features->definitions());
        if (array_diff(array_keys($data['enabled']), $keys) || array_diff($keys, array_keys($data['enabled'])) || count(array_filter($data['enabled'], 'is_bool')) !== count($keys)) {
            throw ValidationException::withMessages(['enabled' => 'Preset must contain exactly the supported feature keys with boolean values.']);
        }
        foreach ($features->presets() as $preset) {
            if (strcasecmp($preset['label'], $data['label']) === 0) {
                throw ValidationException::withMessages(['label' => 'This name is reserved for a built-in preset.']);
            }
        }
        return ['label' => $data['label'], 'description' => $data['description'] ?? '', 'enabled' => json_encode($data['enabled'], JSON_THROW_ON_ERROR), 'updated_at' => now()];
    }

    public function store(Request $request, MarketplaceFeatureService $features): RedirectResponse
    {
        DB::table('marketplace_custom_presets')->insert($this->values($request, $features) + ['created_at' => now()]);
        return back()->with('success', 'Custom preset saved.');
    }

    public function update(Request $request, int $id, MarketplaceFeatureService $features): RedirectResponse
    {
        abort_unless(DB::table('marketplace_custom_presets')->where('id', $id)->exists(), 404);
        DB::table('marketplace_custom_presets')->where('id', $id)->update($this->values($request, $features, $id));
        return back()->with('success', 'Custom preset updated.');
    }

    public function destroy(int $id): RedirectResponse
    {
        abort_unless(DB::table('marketplace_custom_presets')->where('id', $id)->delete(), 404);
        return back()->with('success', 'Custom preset deleted.');
    }
}

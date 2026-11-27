<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketplaceFeatureService
{
    private ?array $snapshot = null;

    public function definitions(): array
    {
        return config('marketplace-features', []);
    }

    public function configured(): array
    {
        if ($this->snapshot !== null) {
            return $this->snapshot;
        }

        $defaults = array_fill_keys(array_keys($this->definitions()), true);
        $stored = DB::table('marketplace_features')->pluck('enabled', 'feature')->all();

        return $this->snapshot = array_replace($defaults, array_map(
            fn ($value) => (bool) $value,
            array_intersect_key($stored, $defaults),
        ));
    }

    public function all(): array
    {
        $configured = $this->configured();
        $effective = [];
        foreach ($configured as $key => $value) {
            $effective[$key] = $this->resolve($key, $configured, []);
        }

        return $effective;
    }

    private function resolve(string $key, array $configured, array $visited): bool
    {
        if (! ($configured[$key] ?? false) || in_array($key, $visited, true)) {
            return false;
        }
        $visited[] = $key;
        foreach ($this->definitions()[$key]['requires'] ?? [] as $dependency) {
            if (! $this->resolve($dependency, $configured, $visited)) {
                return false;
            }
        }

        return true;
    }

    public function enabled(string $feature): bool
    {
        return $this->all()[$feature] ?? false;
    }

    public function allowsPath(string $path): bool
    {
        $path = trim($path, '/');
        foreach ($this->definitions() as $key => $definition) {
            if (Str::is($definition['paths'], $path)
                && ! Str::is($definition['exceptions'], $path)
                && ! $this->enabled($key)) {
                return false;
            }
        }

        return true;
    }

    public function categories(): array
    {
        return config('marketplace-feature-presets.categories');
    }

    public function presets(): array
    {
        $defaults = array_fill_keys(array_keys($this->definitions()), false);
        return collect(config('marketplace-feature-presets.presets'))->map(function ($preset) use ($defaults) {
            $preset['enabled'] = $preset['features'] === null
                ? array_fill_keys(array_keys($defaults), true)
                : array_replace($defaults, array_fill_keys($preset['features'], true));
            unset($preset['features']);
            return $preset;
        })->all();
    }

    public function customPresets(): array
    {
        $defaults = array_fill_keys(array_keys($this->definitions()), false);
        return DB::table('marketplace_custom_presets')->orderBy('label')->get()->mapWithKeys(function ($row) use ($defaults) {
            return ['custom-'.$row->id => [
                'label' => $row->label, 'description' => $row->description,
                'enabled' => array_replace($defaults, array_intersect_key(json_decode($row->enabled, true, 512, JSON_THROW_ON_ERROR), $defaults)),
                'custom' => true, 'id' => $row->id,
            ]];
        })->all();
    }

    public function availablePresets(): array
    {
        return $this->presets() + $this->customPresets();
    }

    public function applyPreset(string $preset, int $actorId): void
    {
        $presets = $this->availablePresets();
        abort_unless(isset($presets[$preset]), 404);
        $this->updateMany($presets[$preset]['enabled'], $actorId);
    }

    public function update(string $feature, bool $enabled, int $actorId): void
    {
        $this->updateMany([$feature => $enabled], $actorId);
    }

    private function updateMany(array $changes, int $actorId): void
    {
        foreach ($changes as $feature => $enabled) {
            abort_unless(array_key_exists($feature, $this->definitions()), 404);
        }
        ksort($changes);
        DB::transaction(function () use ($changes, $actorId): void {
            foreach ($changes as $feature => $enabled) {
                DB::table('marketplace_features')->insertOrIgnore([
                    'feature' => $feature, 'enabled' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $previous = (bool) DB::table('marketplace_features')->where('feature', $feature)->lockForUpdate()->value('enabled');
                if ($previous === $enabled) {
                    continue;
                }
                DB::table('marketplace_features')->where('feature', $feature)->update(['enabled' => $enabled, 'updated_at' => now()]);
                DB::table('marketplace_feature_changes')->insert([
                    'feature' => $feature, 'previous_enabled' => $previous, 'enabled' => $enabled,
                    'actor_id' => $actorId, 'created_at' => now(),
                ]);
            }
        }, 3);

        $this->snapshot = null;
        Cache::forget('seo.sitemap.index');
    }
}

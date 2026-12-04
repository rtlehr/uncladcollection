<?php

namespace App\Commerce\Configuration;

use App\Enums\AssetConfigurationDisplayType;
use App\Enums\AssetConfigurationRuleType;
use App\Models\Asset;
use App\Models\ProductVariant;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConfigurationManager
{
    public function saveMany(Asset $asset, array $groups): void
    {
        DB::transaction(function () use ($asset, $groups): void {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $existing = $asset->configurationGroups()->with('values')->get()->keyBy('id');
            $variants = ProductVariant::where('asset_id', $asset->id)->lockForUpdate()->get();
            $protected = $variants->filter(fn ($variant) => $variant->is_active || $variant->on_hand > 0);
            $referenced = $variants->flatMap(fn ($variant) => $variant->option_value_ids)->unique()->all();
            $eligibleBefore = $existing->filter(fn ($group) => $group->is_active && $group->display_type->usesValues() && ! $group->allows_multiple)
                ->flatMap(fn ($group) => $group->values->where('is_active', true)->pluck('id'))->all();
            $eligibleAfter = [];
            $seenGroups = [];
            $seenValues = [];

            foreach (array_values($groups) as $groupIndex => $groupData) {
                $displayType = AssetConfigurationDisplayType::from($groupData['display_type']);
                $groupId = $groupData['id'] ?? null;
                if (! array_key_exists('id', $groupData)) {
                    $code = Str::slug(($groupData['code'] ?? '') ?: $groupData['name'], '_');
                    $groupId = $existing->first(fn ($candidate) => $candidate->code === $code && ! isset($seenGroups[$candidate->id]))?->id;
                }
                $group = $groupId ? $existing->get((int) $groupId) : null;
                if ($groupId && (! $group || isset($seenGroups[$groupId]))) {
                    throw ValidationException::withMessages(['configurations' => 'An option group is invalid or no longer exists. Reload the product.']);
                }
                $attributes = [
                    'name' => $groupData['name'],
                    'code' => $this->uniqueCode($asset, ($groupData['code'] ?? '') ?: $groupData['name'], $groupIndex, $group?->id),
                    'display_type' => $displayType,
                    'is_required' => (bool) ($groupData['is_required'] ?? false),
                    'allows_multiple' => $displayType === AssetConfigurationDisplayType::Checkbox
                        ? (bool) ($groupData['allows_multiple'] ?? true)
                        : false,
                    'placeholder' => Arr::get($groupData, 'placeholder'),
                    'help_text' => Arr::get($groupData, 'help_text'),
                    'minimum_value' => Arr::get($groupData, 'minimum_value'),
                    'maximum_value' => Arr::get($groupData, 'maximum_value'),
                    'step_value' => Arr::get($groupData, 'step_value'),
                    'sort_order' => ($groupIndex + 1) * 10,
                    'is_active' => (bool) ($groupData['is_active'] ?? true),
                ];
                if ($group) { $group->update($attributes); } else { $group = $asset->configurationGroups()->create($attributes); }
                $seenGroups[$group->id] = true;

                if (! $displayType->usesValues()) {
                    continue;
                }

                foreach (array_values($groupData['values'] ?? []) as $valueIndex => $valueData) {
                    $valueId = $valueData['id'] ?? null;
                    if (! array_key_exists('id', $valueData)) {
                        $code = Str::slug($valueData['value'] ?? $valueData['label'], '_');
                        $valueId = $existing->get($group->id)?->values->first(fn ($candidate) => Str::slug($candidate->value, '_') === $code && ! isset($seenValues[$candidate->id]))?->id;
                    }
                    $value = $valueId ? $existing->get($group->id)?->values->firstWhere('id', (int) $valueId) : null;
                    if ($valueId && (! $value || isset($seenValues[$valueId]))) {
                        throw ValidationException::withMessages(['configurations' => 'An option value is invalid or no longer exists. Reload the product.']);
                    }
                    $attributes = [
                        'label' => $valueData['label'],
                        'value' => Str::slug($valueData['value'] ?? $valueData['label'], '_') ?: 'value_'.($valueIndex + 1),
                        'description' => Arr::get($valueData, 'description'),
                        'swatch_color' => Arr::get($valueData, 'swatch_color'),
                        'image_path' => Arr::get($valueData, 'image_path'),
                        'is_default' => (bool) ($valueData['is_default'] ?? false),
                        'is_active' => (bool) ($valueData['is_active'] ?? true),
                        'sort_order' => ($valueIndex + 1) * 10,
                    ];
                    // Preserve unchanged legacy internal values and IDs, even if originally seeded with uppercase codes.
                    if ($value && ($valueData['value'] ?? null) === $value->value) {
                        $attributes['value'] = $value->value;
                    }
                    if ($value && $attributes['value'] !== $value->value && $protected->contains(fn ($variant) => in_array($value->id, $variant->option_value_ids))) {
                        throw ValidationException::withMessages(['configurations' => 'Cannot change the internal value of an option used by an active or stocked SKU. Rename its label instead.']);
                    }
                    if ($group->values()->withTrashed()->where('value', $attributes['value'])->when($value, fn ($query) => $query->whereKeyNot($value->id))->exists()) {
                        throw ValidationException::withMessages(['configurations' => 'Option internal values must be unique, including retained historical values.']);
                    }
                    if ($value) { $value->update($attributes); } else { $value = $group->values()->create($attributes); }
                    $seenValues[$value->id] = true;
                    if ($group->is_active && ! $group->allows_multiple && $value->is_active) {
                        $eligibleAfter[] = $value->id;
                    }
                    $value->rules()->whereNull('asset_offering_id')->where('rule_type', AssetConfigurationRuleType::FixedAdjustment->value)->delete();

                    $adjustment = (int) ($valueData['price_adjustment_cents'] ?? 0);
                    if ($adjustment !== 0) {
                        $value->rules()->create([
                            'rule_type' => AssetConfigurationRuleType::FixedAdjustment,
                            'amount_cents' => $adjustment,
                            'currency' => strtoupper($valueData['currency'] ?? 'USD'),
                            'is_active' => true,
                        ]);
                    }
                }
            }

            foreach ($protected as $variant) {
                $lost = array_intersect($variant->option_value_ids, array_diff($eligibleBefore, $eligibleAfter));
                if ($lost) {
                    throw ValidationException::withMessages(['configurations' => "Cannot remove or disable options used by SKU {$variant->sku} ({$variant->on_hand} on hand). Adjust stock to zero and retire the variant first."]);
                }
            }
            foreach ($existing as $group) {
                foreach ($group->values as $value) {
                    if (! isset($seenValues[$value->id])) {
                        in_array($value->id, $referenced) ? $value->delete() : $value->forceDelete();
                    }
                }
                if (! isset($seenGroups[$group->id])) {
                    // Keep the group if any historical variant still references one of its values.
                    $historical = $group->values()->withTrashed()->whereIn('id', $referenced)->exists();
                    $historical ? $group->delete() : $group->forceDelete();
                }
            }
        });
    }

    public function calculateAdjustment(
        iterable $groups,
        ConfigurationSelection $selection,
        ?int $offeringId = null,
    ): int {
        $adjustment = 0;
        $selections = $selection->values();

        foreach ($groups as $group) {
            $selected = Arr::wrap($selections[$group->code] ?? []);

            foreach ($group->values as $value) {
                if (! in_array($value->value, $selected, true)) {
                    continue;
                }

                foreach ($value->rules->where('is_active', true) as $rule) {
                    if ($rule->asset_offering_id !== null && $rule->asset_offering_id !== $offeringId) {
                        continue;
                    }

                    if ($rule->rule_type === AssetConfigurationRuleType::FixedAdjustment) {
                        $adjustment += (int) $rule->amount_cents;
                    }
                }
            }
        }

        return $adjustment;
    }

    private function uniqueCode(Asset $asset, string $source, int $index, ?int $ignoreId = null): string
    {
        $base = Str::slug($source, '_') ?: 'option_'.($index + 1);
        $code = $base;
        $counter = 2;

        while ($asset->configurationGroups()->withTrashed()->where('code', $code)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
            $code = $base.'_'.$counter++;
        }

        return $code;
    }
}

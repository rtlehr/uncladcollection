<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductInventoryService
{
    public function createVariant(Asset $asset, array $data): ProductVariant
    {
        return DB::transaction(function () use ($asset, $data) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $this->assertPhysical($asset);
            $ids = array_map('intval', $data['option_value_ids'] ?? []);
            sort($ids, SORT_NUMERIC);
            $groups = $asset->activeConfigurationGroups()->with('activeValues')->get();
            $eligible = $groups->filter(fn ($group) => $group->display_type->usesValues() && ! $group->allows_multiple);
            $seen = [];
            foreach ($ids as $id) {
                $group = $eligible->first(fn ($group) => $group->activeValues->contains('id', $id));
                if (! $group || isset($seen[$group->id])) {
                    throw ValidationException::withMessages(['option_value_ids' => 'Select at most one active value from each eligible option group on this product.']);
                }
                $seen[$group->id] = true;
            }
            $dimensions = array_map('intval', array_keys($seen));
            sort($dimensions, SORT_NUMERIC);
            if ($asset->inventory_group_ids !== null && $asset->inventory_group_ids !== $dimensions) {
                throw ValidationException::withMessages(['option_value_ids' => 'Use the same inventory option groups for every SKU on this product.']);
            }
            if ($asset->inventory_group_ids === null) {
                $catalog = app(ProductAvailabilityService::class)->catalog($asset);
                if ($catalog['tracked'] && (! $catalog['valid'] || ($catalog['variants'] && $catalog['variants'][0]['groups'] !== $dimensions))) {
                    throw ValidationException::withMessages(['option_value_ids' => 'Repair existing inventory combinations before adding new SKUs.']);
                }
                $asset->forceFill(['inventory_group_ids' => $dimensions])->save();
            }
            $key = hash('sha256', json_encode($ids, JSON_THROW_ON_ERROR));
            $sku = strtoupper(trim($data['sku']));
            if (ProductVariant::where('sku', $sku)->exists()) {
                throw ValidationException::withMessages(['sku' => 'This SKU is already in use.']);
            }
            if (ProductVariant::where('asset_id', $asset->id)->where('combination_key', $key)->exists()) {
                throw ValidationException::withMessages(['option_value_ids' => 'This option combination already has a SKU.']);
            }
            return ProductVariant::create([
                'asset_id' => $asset->id, 'sku' => $sku, 'combination_key' => $key,
                'option_value_ids' => $ids, 'inventory_mode' => $data['inventory_mode'], 'on_hand' => 0,
                'low_stock_threshold' => $data['inventory_mode'] === 'stocked' ? ($data['low_stock_threshold'] ?? 0) : 0,
            ]);
        });
    }

    public function adjust(Asset $asset, int $variantId, int $delta, string $reason, ?int $actor): ProductVariant
    {
        return DB::transaction(function () use ($asset, $variantId, $delta, $reason, $actor) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $this->assertPhysical($asset);
            $variant = ProductVariant::where('asset_id', $asset->id)->lockForUpdate()->findOrFail($variantId);
            $balance = $variant->on_hand + $delta;
            if (! $variant->is_active || $variant->inventory_mode !== 'stocked' || $delta === 0 || $balance < $variant->reserved_quantity || $balance > 1000000000) {
                throw ValidationException::withMessages(['delta' => 'Only stocked variants accept non-zero adjustments resulting in a valid balance that covers all reserved units.']);
            }
            $variant->update(['on_hand' => $balance]);
            $variant->movements()->create(['user_id' => $actor, 'quantity_delta' => $delta, 'balance_after' => $balance, 'reason' => $reason]);
            return $variant;
        });
    }


    public function generate(Asset $asset, array $data): int
    {
        return DB::transaction(function () use ($asset, $data) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $this->assertPhysical($asset);
            $groups = $asset->activeConfigurationGroups()->with('activeValues')->get();
            $combinations = [[]];
            foreach ($data['group_ids'] ?? [] as $id) {
                $group = $groups->firstWhere('id', (int) $id);
                if (! $group || ! $group->display_type->usesValues() || $group->allows_multiple || $group->activeValues->isEmpty()) {
                    throw ValidationException::withMessages(['group_ids' => 'Select saved, active, single-choice groups with available values.']);
                }
                if (count($combinations) * $group->activeValues->count() > 200) {
                    throw ValidationException::withMessages(['group_ids' => 'Generate at most 200 combinations at a time.']);
                }
                $next = [];
                foreach ($combinations as $combination) {
                    foreach ($group->activeValues as $value) {
                        $next[] = [...$combination, (int) $value->id];
                    }
                }
                $combinations = $next;
            }
            $created = 0;
            foreach ($combinations as $ids) {
                sort($ids, SORT_NUMERIC);
                $key = hash('sha256', json_encode($ids, JSON_THROW_ON_ERROR));
                if (ProductVariant::where('asset_id', $asset->id)->where('combination_key', $key)->exists()) {
                    continue;
                }
                // Stable, bounded identifiers; never replace an existing SKU.
                $sku = strtoupper($data['prefix']).'-'.$asset->id.'-'.substr($key, 0, 16);
                $this->createVariant($asset, [
                    'sku' => $sku, 'option_value_ids' => $ids,
                    'inventory_mode' => $data['inventory_mode'],
                    'low_stock_threshold' => $data['low_stock_threshold'] ?? 0,
                ]);
                $created++;
            }
            return $created;
        });
    }

    public function updateVariant(Asset $asset, int $variantId, array $data): ProductVariant
    {
        return DB::transaction(function () use ($asset, $variantId, $data) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $this->assertPhysical($asset);
            $variant = ProductVariant::where('asset_id', $asset->id)->lockForUpdate()->findOrFail($variantId);
            $sku = strtoupper(trim($data['sku']));
            if (ProductVariant::where('sku', $sku)->where('id', '!=', $variant->id)->exists()) {
                throw ValidationException::withMessages(['sku' => 'This SKU is already in use.']);
            }
            if ($variant->on_hand !== 0 && ($data['inventory_mode'] !== $variant->inventory_mode || ! $data['is_active'])) {
                throw ValidationException::withMessages(['inventory_mode' => 'Adjust stock to zero before retiring a variant or changing its inventory method.']);
            }
            if ($data['is_active']) {
                $groups = $asset->activeConfigurationGroups()->with('activeValues')->get();
                $eligible = $groups->filter(fn ($group) => $group->display_type->usesValues() && ! $group->allows_multiple);
                $seen = [];
                foreach ($variant->option_value_ids as $id) {
                    $group = $eligible->first(fn ($group) => $group->activeValues->contains('id', $id));
                    if (! $group || isset($seen[$group->id])) {
                        throw ValidationException::withMessages(['is_active' => 'This combination contains unavailable options. Retire it and create a valid combination instead.']);
                    }
                    $seen[$group->id] = true;
                }
            }
            $variant->update([
                'sku' => $sku, 'inventory_mode' => $data['inventory_mode'],
                'is_active' => $data['is_active'],
                'low_stock_threshold' => $data['inventory_mode'] === 'stocked' ? ($data['low_stock_threshold'] ?? 0) : 0,
            ]);
            return $variant;
        });
    }

    public function repairCombination(Asset $asset, int $variantId, array $ids, string $reason, int $actor): ProductVariant
    {
        return DB::transaction(function () use ($asset, $variantId, $ids, $reason, $actor) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $this->assertPhysical($asset);
            $variant = ProductVariant::where('asset_id', $asset->id)->lockForUpdate()->findOrFail($variantId);
            $groups = $asset->activeConfigurationGroups()->with('activeValues')->get()
                ->filter(fn ($group) => $group->display_type->usesValues() && ! $group->allows_multiple);
            $eligible = $groups->flatMap(fn ($group) => $group->activeValues->pluck('id'))->all();
            if ($variant->reserved_quantity > 0) {
                throw ValidationException::withMessages(['option_value_ids' => 'Resolve open checkout reservations before repairing this SKU.']);
            }
            $old = $variant->option_value_ids;
            $missing = array_diff($old, $eligible);
            $ids = array_map('intval', $ids);
            sort($ids, SORT_NUMERIC);
            if (! $variant->is_active || ! $missing || count($ids) !== count($old) || array_diff(array_intersect($old, $eligible), $ids)) {
                throw ValidationException::withMessages(['option_value_ids' => 'Repair only active variants with unavailable options. Keep valid selections and replace each unavailable selection.']);
            }
            $seen = [];
            foreach ($ids as $id) {
                $group = $groups->first(fn ($group) => $group->activeValues->contains('id', $id));
                if (! $group || isset($seen[$group->id])) {
                    throw ValidationException::withMessages(['option_value_ids' => 'Choose one valid option per group on this product.']);
                }
                $seen[$group->id] = true;
            }
            $dimensions = array_map('intval', array_keys($seen));
            sort($dimensions, SORT_NUMERIC);
            if ($asset->inventory_group_ids !== null && $asset->inventory_group_ids !== $dimensions) {
                throw ValidationException::withMessages(['option_value_ids' => 'Repair must use the product inventory option groups.']);
            }
            $key = hash('sha256', json_encode($ids, JSON_THROW_ON_ERROR));
            if (ProductVariant::where('asset_id', $asset->id)->where('combination_key', $key)->whereKeyNot($variant->id)->exists()) {
                throw ValidationException::withMessages(['option_value_ids' => 'Another SKU already owns this combination. No inventory was changed.']);
            }
            $history = $variant->combination_repairs ?? [];
            $history[] = ['previous_ids' => $old, 'replacement_ids' => $ids, 'reason' => $reason, 'user_id' => $actor, 'at' => now()->toISOString()];
            $variant->update(['option_value_ids' => $ids, 'combination_key' => $key, 'combination_repairs' => $history]);
            if ($asset->inventory_group_ids === null && app(ProductAvailabilityService::class)->catalog($asset)['valid']) {
                $asset->forceFill(['inventory_group_ids' => $dimensions])->save();
            }
            return $variant;
        });
    }

    public function updateThreshold(Asset $asset, int $variantId, int $threshold): void
    {
        DB::transaction(function () use ($asset, $variantId, $threshold) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $this->assertPhysical($asset);
            $variant = ProductVariant::where('asset_id', $asset->id)->lockForUpdate()->findOrFail($variantId);
            if (! $variant->is_active || $variant->inventory_mode !== 'stocked' || $threshold < 0 || $threshold > 1000000000) {
                throw ValidationException::withMessages(['low_stock_threshold' => 'Choose an active stocked variant and a valid threshold.']);
            }
            $variant->update(['low_stock_threshold' => $threshold]);
        });
    }

    private function assertPhysical(Asset $asset): void
    {
        if (! $asset->fulfillment_type?->requiresShipment()) {
            throw ValidationException::withMessages(['sku' => 'Inventory is only available for physical and hybrid products.']);
        }
    }
}

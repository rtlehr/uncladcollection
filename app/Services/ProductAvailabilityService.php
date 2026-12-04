<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CartItem;
use App\Models\ProductVariant;
use Illuminate\Validation\ValidationException;

/** Read-only availability, net of open checkout reservations. */
class ProductAvailabilityService
{
    public function catalog(Asset $asset): array
    {
        $variants = ProductVariant::where('asset_id', $asset->id)->get();
        if ($variants->isEmpty()) {
            return ['tracked' => false, 'valid' => true, 'groups' => [], 'variants' => []];
        }
        $groups = $asset->activeConfigurationGroups()->with('activeValues')->get()
            ->filter(fn ($g) => $g->display_type->usesValues() && ! $g->allows_multiple);
        $map = [];
        foreach ($groups as $group) {
            foreach ($group->activeValues as $value) {
                $map[$value->id] = [$group->id, $group->code, $value->value];
            }
        }
        $dimensions = $asset->inventory_group_ids;
        $valid = $asset->fulfillment_type?->requiresShipment() === true;
        $rows = [];
        foreach ($variants as $variant) {
            $ids = []; $selection = []; $usable = true;
            foreach ($variant->option_value_ids as $id) {
                if (! isset($map[$id]) || in_array($map[$id][0], $ids, true)) { $usable = false; break; }
                [$groupId, $code, $value] = $map[$id];
                $ids[] = $groupId; $selection[$code] = $value;
            }
            sort($ids, SORT_NUMERIC);
            if ($variant->is_active) {
                if ($usable && $dimensions === null) $dimensions = $ids;
                if (! $usable || $dimensions !== $ids) $valid = false;
            }
            if ($usable) {
                $rows[] = ['id' => $variant->id, 'sku' => $variant->sku, 'selections' => $selection, 'groups' => $ids,
                    'active' => $variant->is_active, 'mode' => $variant->inventory_mode,
                    'available' => $variant->inventory_mode === 'stocked' ? max(0, $variant->on_hand - $variant->reserved_quantity) : null];
            }
        }
        $dimensions ??= [];
        $codes = [];
        foreach ($dimensions as $id) {
            $group = $groups->firstWhere('id', $id);
            if (! $group) $valid = false;
            else $codes[] = $group->code;
        }
        return ['tracked' => true, 'valid' => $valid, 'groups' => $codes,
            'variants' => array_values(array_filter($rows, fn ($row) => $row['groups'] === $dimensions))];
    }

    public function match(array $catalog, array $selections): ?array
    {
        if (! $catalog['tracked']) return null;
        if ($catalog['valid']) {
            foreach ($catalog['variants'] as $row) {
                if (! $row['active']) continue;
                foreach ($catalog['groups'] as $code) {
                    if (! isset($selections[$code], $row['selections'][$code]) || ! is_scalar($selections[$code]) || (string) $selections[$code] !== (string) $row['selections'][$code]) continue 2;
                }
                return $row;
            }
        }
        throw ValidationException::withMessages(['cart' => 'The selected product combination is unavailable. Choose another option or contact the store.']);
    }

    /** Aggregate across offerings, personalization and shipping addresses. */
    public function assertCart(iterable $items): void
    {
        $catalogs = []; $totals = [];
        foreach ($items as $item) {
            if (! $item->asset_id) continue;
            $asset = $item->asset;
            if (! $asset) continue;
            $catalog = $catalogs[$asset->id] ??= $this->catalog($asset);
            $variant = $this->match($catalog, (array) ($item->configuration_snapshot['selections'] ?? []));
            $originalId = $item->configuration_snapshot['inventory_variant_id'] ?? null;
            if ($originalId !== null && (int) $originalId !== ($variant['id'] ?? null)) {
                throw ValidationException::withMessages(['cart' => 'A product configuration has changed. Remove the affected item and select it again.']);
            }
            if (! $variant) continue;
            $id = $variant['id'];
            $totals[$id] = ($totals[$id] ?? 0) + (int) $item->quantity;
            if ($variant['mode'] === 'stocked' && $totals[$id] > $variant['available']) {
                throw ValidationException::withMessages(['cart' => 'Not enough stock for the selected product combination. Available: '.$variant['available'].'.']);
            }
        }
    }

    public function assertUserProductCart(int $userId, int $assetId): void
    {
        $this->assertCart(CartItem::where('user_id', $userId)->where('asset_id', $assetId)->with('asset')->get());
    }

    public function publicCatalog(Asset $asset): array
    {
        $catalog = $this->catalog($asset);
        $catalog['variants'] = array_map(function ($row) {
            unset($row['id'], $row['sku'], $row['groups']);
            return $row;
        }, $catalog['variants']);
        return $catalog;
    }
}

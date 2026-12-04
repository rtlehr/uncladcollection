<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Services\ProductInventoryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductInventoryDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Inventory demonstration data is restricted to local and testing environments.');
        }
        DB::transaction(function () {
            if (Asset::withTrashed()->where('slug', 'inventory-demo-shirt')->exists()) {
                $this->command?->info('Inventory demo already exists; no changes made.');
                return;
            }
            $asset = Asset::create(['title' => '[DEMO] Inventory T-Shirt', 'slug' => 'inventory-demo-shirt', 'asset_type' => 'product', 'status' => 'draft', 'is_active' => false, 'description' => 'Inventory administration sample; not intended for sale.', 'fulfillment_type' => 'physical', 'allows_quantity' => true, 'collects_shipping_address' => true, 'shipping_address_required' => true]);
            $size = $asset->configurationGroups()->create(['name' => 'Size', 'code' => 'size', 'display_type' => 'select', 'is_required' => true, 'is_active' => true]);
            $medium = $size->values()->create(['label' => 'Medium', 'value' => 'M', 'is_active' => true]);
            $large = $size->values()->create(['label' => 'Large', 'value' => 'L', 'is_active' => true]);
            $color = $asset->configurationGroups()->create(['name' => 'Color', 'code' => 'color', 'display_type' => 'select', 'is_required' => true, 'is_active' => true]);
            $black = $color->values()->create(['label' => 'Black', 'value' => 'black', 'is_active' => true]);
            $white = $color->values()->create(['label' => 'White', 'value' => 'white', 'is_active' => true]);
            $service = app(ProductInventoryService::class);
            foreach ([['DEMO-INV-BLK-M', [$medium->id, $black->id], 'stocked', 12], ['DEMO-INV-BLK-L', [$large->id, $black->id], 'stocked', 2], ['DEMO-INV-WHT-M', [$medium->id, $white->id], 'made_to_order', 0], ['DEMO-INV-WHT-L', [$large->id, $white->id], 'unlimited', 0]] as [$sku, $ids, $mode, $stock]) {
                $variant = $service->createVariant($asset, ['sku' => $sku, 'option_value_ids' => $ids, 'inventory_mode' => $mode, 'low_stock_threshold' => 3]);
                if ($stock) $service->adjust($asset, $variant->id, $stock, 'Demo opening stock', null);
            }
        });
    }
}

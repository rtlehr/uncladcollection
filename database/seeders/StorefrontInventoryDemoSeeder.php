<?php

namespace Database\Seeders;

use App\Enums\AssetFileRole;
use App\Models\Asset;
use App\Models\LicenseType;
use App\Services\ProductInventoryService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Separate demo: never modifies the existing administrative inventory fixture. */
class StorefrontInventoryDemoSeeder extends CommerceDemoSeeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) throw new RuntimeException('Development and testing only.');
        DB::transaction(function () {
            if (Asset::withTrashed()->where('slug', 'storefront-inventory-demo')->exists()) return;
            $license = LicenseType::firstOrCreate(['slug' => 'commerce-demo-physical-purchase'], ['name' => 'Demo Physical Purchase', 'description' => 'Physical product demo', 'price_cents' => 0, 'currency' => 'USD', 'is_active' => true]);
            if (! $license->is_active) throw new RuntimeException('Enable the physical demo purchase license first.');
            $asset = Asset::create(['slug' => 'storefront-inventory-demo', 'title' => '[DEMO] Inventory Photo Print', 'description' => 'Local test product. Choose print size and finish.', 'asset_type' => 'product', 'status' => 'draft', 'is_active' => false, 'fulfillment_type' => 'physical', 'allows_quantity' => true, 'collects_shipping_address' => true, 'shipping_address_required' => true]);
            $preview = $this->file($asset, 'coastal-morning-preview.jpg', AssetFileRole::Preview, false, 10);
            $asset->offerings()->create(['license_type_id' => $license->id, 'name' => 'Physical print', 'price_cents' => 1499, 'price_override_cents' => 1499, 'currency' => 'USD', 'image_units' => 0, 'video_units' => 0, 'include_all_active_files' => false, 'is_active' => true]);
            $size = $asset->configurationGroups()->create(['name' => 'Size', 'code' => 'size', 'display_type' => 'select', 'is_required' => true, 'is_active' => true]);
            $finish = $asset->configurationGroups()->create(['name' => 'Finish', 'code' => 'finish', 'display_type' => 'select', 'is_required' => true, 'is_active' => true]);
            $small = $size->values()->create(['label' => 'Small', 'value' => 'small', 'is_active' => true]);
            $large = $size->values()->create(['label' => 'Large', 'value' => 'large', 'is_active' => true]);
            $matte = $finish->values()->create(['label' => 'Matte', 'value' => 'matte', 'is_active' => true]);
            $gloss = $finish->values()->create(['label' => 'Gloss', 'value' => 'gloss', 'is_active' => true]);
            $asset->configurationGroups()->create(['name' => 'Gift message', 'code' => 'gift_message', 'display_type' => 'text', 'is_required' => false, 'is_active' => true]);
            $service = app(ProductInventoryService::class);
            foreach ([['SM-MATTE', $small, $matte, 'stocked', 12], ['LG-MATTE', $large, $matte, 'stocked', 2], ['SM-GLOSS', $small, $gloss, 'stocked', 0], ['LG-GLOSS', $large, $gloss, 'made_to_order', 0]] as [$suffix, $a, $b, $mode, $stock]) {
                $variant = $service->createVariant($asset, ['sku' => 'DEMO-SF-'.$suffix, 'inventory_mode' => $mode, 'option_value_ids' => [$a->id, $b->id], 'low_stock_threshold' => 3]);
                if ($stock) $service->adjust($asset, $variant->id, $stock, 'Demo opening stock', null);
            }
            $asset->update(['primary_preview_file_id' => $preview->id, 'status' => 'published', 'is_active' => true, 'published_at' => now()->subMinute()]);
        });
    }
}

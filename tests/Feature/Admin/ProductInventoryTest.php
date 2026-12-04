<?php

namespace Tests\Feature\Admin;

use App\Models\Asset;
use App\Models\Permission;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\ProductInventoryService;
use Tests\TestCase;

class ProductInventoryTest extends TestCase
{
    private function inventoryAdmin(): User
    {
        $user = User::factory()->create();
        foreach (['view_admin', 'manage_images'] as $name) {
            $permission = Permission::firstOrCreate(['name' => $name], ['label' => $name, 'group_name' => 'Assets', 'is_system' => true, 'is_locked' => false]);
            $user->permissions()->syncWithoutDetaching([$permission->id]);
        }
        return $user;
    }

    public function test_stock_adjustments_are_audited_and_cannot_make_stock_negative(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $admin = $this->inventoryAdmin();
        $url = "/admin/assets/{$asset->id}/inventory/variants";
        $this->actingAs($admin)->post($url, ['sku' => 'shirt-1', 'inventory_mode' => 'stocked'])->assertSessionHasNoErrors();
        $variant = ProductVariant::where('sku', 'SHIRT-1')->firstOrFail();
        $this->post($url.'/'.$variant->id.'/adjust', ['delta' => 12, 'reason' => 'Opening stock'])->assertSessionHasNoErrors();
        $this->post($url.'/'.$variant->id.'/adjust', ['delta' => -3, 'reason' => 'Damaged'])->assertSessionHasNoErrors();
        $this->post($url.'/'.$variant->id.'/adjust', ['delta' => -10, 'reason' => 'Invalid'])->assertSessionHasErrors('delta');
        $this->assertSame(9, $variant->fresh()->on_hand);
        $this->assertSame(2, $variant->movements()->count());
        $this->assertDatabaseHas('product_stock_movements', ['product_variant_id' => $variant->id, 'user_id' => $admin->id, 'balance_after' => 9]);
    }

    public function test_duplicate_skus_and_combinations_are_rejected(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $url = "/admin/assets/{$asset->id}/inventory/variants";
        $this->actingAs($this->inventoryAdmin())->post($url, ['sku' => 'first', 'inventory_mode' => 'made_to_order'])->assertSessionHasNoErrors();
        $this->post($url, ['sku' => 'FIRST', 'inventory_mode' => 'stocked'])->assertSessionHasErrors('sku');
        $this->post($url, ['sku' => 'second', 'inventory_mode' => 'stocked'])->assertSessionHasErrors('option_value_ids');
        $this->assertSame(1, ProductVariant::count());
    }

    public function test_digital_products_and_unauthorized_users_cannot_create_inventory(): void
    {
        $digital = Asset::factory()->create();
        $physical = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $data = ['sku' => 'demo', 'inventory_mode' => 'stocked'];
        $this->actingAs(User::factory()->create())->post("/admin/assets/{$physical->id}/inventory/variants", $data)->assertForbidden();
        $this->actingAs($this->inventoryAdmin())->post("/admin/assets/{$digital->id}/inventory/variants", $data)->assertSessionHasErrors('sku');
        $this->assertSame(0, ProductVariant::count());
    }

    public function test_foreign_option_values_and_cross_product_adjustments_are_rejected(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $other = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $group = $other->configurationGroups()->create(['name' => 'Size', 'code' => 'size', 'display_type' => 'select', 'is_active' => true]);
        $value = $group->values()->create(['label' => 'Large', 'value' => 'L', 'is_active' => true]);
        $variant = app(ProductInventoryService::class)->createVariant($other, ['sku' => 'other', 'inventory_mode' => 'stocked', 'option_value_ids' => [$value->id]]);
        $url = "/admin/assets/{$asset->id}/inventory/variants";
        $this->actingAs($this->inventoryAdmin())->post($url, ['sku' => 'foreign', 'inventory_mode' => 'stocked', 'option_value_ids' => [$value->id]])->assertSessionHasErrors('option_value_ids');
        $this->post($url.'/'.$variant->id.'/adjust', ['delta' => 5, 'reason' => 'Invalid'])->assertNotFound();
    }

    public function test_inventory_demo_is_repeatable_and_has_low_stock(): void
    {
        $this->seed(\Database\Seeders\ProductInventoryDemoSeeder::class);
        $this->seed(\Database\Seeders\ProductInventoryDemoSeeder::class);
        $this->assertSame(4, ProductVariant::count());
        $this->assertDatabaseHas('product_variants', ['sku' => 'DEMO-INV-BLK-L', 'on_hand' => 2, 'low_stock_threshold' => 3]);
        $this->assertDatabaseCount('product_stock_movements', 2);
    }

    public function test_bulk_generation_preserves_existing_combinations_and_stock(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $size = $asset->configurationGroups()->create(['name' => 'Size', 'code' => 'size', 'display_type' => 'select', 'is_active' => true]);
        $color = $asset->configurationGroups()->create(['name' => 'Color', 'code' => 'color', 'display_type' => 'select', 'is_active' => true]);
        foreach (['M', 'L'] as $label) {
            $size->values()->create(['label' => $label, 'value' => $label, 'is_active' => true]);
        }
        foreach (['Black', 'White'] as $label) {
            $color->values()->create(['label' => $label, 'value' => $label, 'is_active' => true]);
        }
        $url = "/admin/assets/{$asset->id}/inventory/variants";
        $data = ['prefix' => 'shirt', 'group_ids' => [$size->id, $color->id], 'inventory_mode' => 'stocked'];
        $this->actingAs($this->inventoryAdmin())->post($url.'/generate', $data)->assertSessionHasNoErrors();
        $this->assertSame(4, ProductVariant::count());
        $variant = ProductVariant::firstOrFail();
        $this->post($url.'/'.$variant->id.'/adjust', ['delta' => 5, 'reason' => 'Opening stock'])->assertSessionHasNoErrors();
        $this->post($url.'/generate', array_replace($data, ['prefix' => 'different']))->assertSessionHasNoErrors();
        $this->assertSame(4, ProductVariant::count());
        $this->assertSame(5, $variant->fresh()->on_hand);
        $this->assertSame($variant->sku, $variant->fresh()->sku);
    }

    public function test_retirement_and_mode_changes_preserve_stock_history(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $url = "/admin/assets/{$asset->id}/inventory/variants";
        $this->actingAs($this->inventoryAdmin())->post($url, ['sku' => 'retire-me', 'inventory_mode' => 'stocked'])->assertSessionHasNoErrors();
        $variant = ProductVariant::firstOrFail();
        $endpoint = $url.'/'.$variant->id;
        $data = ['sku' => 'renamed', 'inventory_mode' => 'stocked', 'is_active' => false];
        $this->post($endpoint.'/adjust', ['delta' => 3, 'reason' => 'Opening'])->assertSessionHasNoErrors();
        $this->patch($endpoint, $data)->assertSessionHasErrors('inventory_mode');
        $this->patch($endpoint, array_replace($data, ['is_active' => true, 'inventory_mode' => 'unlimited']))->assertSessionHasErrors('inventory_mode');
        $this->post($endpoint.'/adjust', ['delta' => -3, 'reason' => 'Removed'])->assertSessionHasNoErrors();
        $this->patch($endpoint, $data)->assertSessionHasNoErrors();
        $this->assertFalse($variant->fresh()->is_active);
        $this->assertSame('RENAMED', $variant->fresh()->sku);
        $this->assertSame(2, $variant->movements()->count());
        $this->post($endpoint.'/adjust', ['delta' => 1, 'reason' => 'Invalid'])->assertSessionHasErrors('delta');
        $this->patch($endpoint, array_replace($data, ['is_active' => true, 'inventory_mode' => 'made_to_order']))->assertSessionHasNoErrors();
        $this->assertTrue($variant->fresh()->is_active);
    }

    public function test_generation_and_editing_are_scoped_to_authorized_products(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $other = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $group = $other->configurationGroups()->create(['name' => 'Size', 'code' => 'size', 'display_type' => 'select', 'is_active' => true]);
        $group->values()->create(['label' => 'M', 'value' => 'M', 'is_active' => true]);
        $variant = app(ProductInventoryService::class)->createVariant($other, ['sku' => 'foreign', 'inventory_mode' => 'stocked']);
        $url = "/admin/assets/{$asset->id}/inventory/variants";
        $data = ['prefix' => 'test', 'group_ids' => [$group->id], 'inventory_mode' => 'stocked'];
        $edit = ['sku' => 'changed', 'inventory_mode' => 'stocked', 'is_active' => true];
        $this->actingAs(User::factory()->create())->post($url.'/generate', $data)->assertForbidden();
        $this->patch($url.'/'.$variant->id, $edit)->assertForbidden();
        $this->actingAs($this->inventoryAdmin())->post($url.'/generate', $data)->assertSessionHasErrors('group_ids');
        $this->patch($url.'/'.$variant->id, $edit)->assertNotFound();
        $this->assertSame('FOREIGN', $variant->fresh()->sku);
    }
    public function test_configuration_saves_preserve_variant_ids_and_block_removal(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $group = $asset->configurationGroups()->create(['name' => 'Size', 'code' => 'size', 'display_type' => 'select', 'is_active' => true]);
        $value = $group->values()->create(['label' => 'XL', 'value' => 'XL', 'is_active' => true]);
        $service = app(ProductInventoryService::class);
        $variant = $service->createVariant($asset, ['sku' => 'shirt-xl', 'inventory_mode' => 'stocked', 'option_value_ids' => [$value->id]]);
        $admin = $this->inventoryAdmin();
        $service->adjust($asset, $variant->id, 10, 'Opening', $admin->id);
        $url = "/admin/assets/{$asset->id}/configurations";
        $payload = ['id' => $group->id, 'name' => 'Size', 'code' => 'size', 'display_type' => 'select', 'values' => [['id' => $value->id, 'label' => 'Extra Large', 'value' => 'XL']]];
        $this->actingAs($admin)->put($url, ['configurations' => [$payload]])->assertSessionHasNoErrors();
        $this->assertSame('Extra Large', $value->fresh()->label);
        $this->assertSame([$value->id], $variant->fresh()->option_value_ids);
        $this->put($url, ['configurations' => [array_replace($payload, ['values' => []])]])->assertSessionHasErrors('configurations');
        $this->put($url, ['configurations' => []])->assertSessionHasErrors('configurations');
        $this->put($url, ['configurations' => [array_replace($payload, ['is_active' => false])]])->assertSessionHasErrors('configurations');
        $this->assertSame(10, $variant->fresh()->on_hand);
        $this->assertNotNull($value->fresh());
        $this->assertTrue($group->fresh()->is_active);
    }

    public function test_retired_zero_stock_options_can_be_removed_with_history_retained(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $group = $asset->configurationGroups()->create(['name' => 'Size', 'code' => 'size', 'display_type' => 'select', 'is_active' => true]);
        $value = $group->values()->create(['label' => 'XL', 'value' => 'XL', 'is_active' => true]);
        $service = app(ProductInventoryService::class);
        $variant = $service->createVariant($asset, ['sku' => 'retired-xl', 'inventory_mode' => 'stocked', 'option_value_ids' => [$value->id]]);
        $admin = $this->inventoryAdmin();
        $service->updateVariant($asset, $variant->id, ['sku' => $variant->sku, 'inventory_mode' => 'stocked', 'is_active' => false]);
        $this->actingAs($admin)->put("/admin/assets/{$asset->id}/configurations", ['configurations' => []])->assertSessionHasNoErrors();
        $this->assertSoftDeleted('asset_configuration_values', ['id' => $value->id]);
        $this->assertSoftDeleted('asset_configuration_groups', ['id' => $group->id]);
        $this->assertSame([$value->id], $variant->fresh()->option_value_ids);
    }

    public function test_explicit_repair_preserves_stock_and_rejects_duplicate_combinations(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $group = $asset->configurationGroups()->create(['name' => 'Size', 'code' => 'size', 'display_type' => 'select', 'is_active' => true]);
        $old = $group->values()->create(['label' => 'XL', 'value' => 'XL', 'is_active' => true]);
        $other = $group->values()->create(['label' => 'M', 'value' => 'M', 'is_active' => true]);
        $service = app(ProductInventoryService::class);
        $variant = $service->createVariant($asset, ['sku' => 'broken-xl', 'inventory_mode' => 'stocked', 'option_value_ids' => [$old->id]]);
        $service->createVariant($asset, ['sku' => 'existing-m', 'inventory_mode' => 'stocked', 'option_value_ids' => [$other->id]]);
        $admin = $this->inventoryAdmin();
        $service->adjust($asset, $variant->id, 10, 'Opening', $admin->id);
        $oldId = $old->id;
        $old->forceDelete(); // Reproduce the old destructive configuration save.
        $new = $group->values()->create(['label' => 'XL', 'value' => 'XL', 'is_active' => true]);
        $url = "/admin/assets/{$asset->id}/inventory/variants/{$variant->id}/repair";
        $this->actingAs($admin)->post($url, ['option_value_ids' => [$other->id], 'reason' => 'Wrong combination'])->assertSessionHasErrors('option_value_ids');
        $this->post($url, ['option_value_ids' => [$new->id], 'reason' => 'Confirmed XL stock'])->assertSessionHasNoErrors();
        $fresh = $variant->fresh();
        $this->assertSame(10, $fresh->on_hand);
        $this->assertSame(1, $fresh->movements()->count());
        $this->assertSame([$new->id], $fresh->option_value_ids);
        $this->assertSame([$oldId], $fresh->combination_repairs[0]['previous_ids']);
        $this->post($url, ['option_value_ids' => [$new->id], 'reason' => 'Already valid'])->assertSessionHasErrors('option_value_ids');
    }
    public function test_inventory_dashboard_filters_reserved_stock_and_enforces_permissions(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $variant = app(ProductInventoryService::class)->createVariant($asset, ['sku' => 'DASHBOARD-1', 'inventory_mode' => 'stocked', 'low_stock_threshold' => 3]);
        $variant->forceFill(['on_hand' => 5, 'reserved_quantity' => 3])->save();
        $this->actingAs(User::factory()->create())->get('/admin/assets/inventory')->assertForbidden();
        $this->actingAs($this->inventoryAdmin())->get('/admin/assets/inventory?status=low')->assertOk()->assertInertia(fn ($page) => $page->component('Admin/Assets/Inventory')->has('variants.data', 1)->where('variants.data.0.sku', 'DASHBOARD-1')->where('metrics.Available units', 2));
        $this->get('/admin/assets/inventory?status=out')->assertOk()->assertInertia(fn ($page) => $page->has('variants.data', 0));
        $this->get('/admin/assets/inventory/export?search=DASHBOARD-1')->assertOk()->assertDownload('inventory.csv');
    }

    public function test_dashboard_threshold_update_preserves_inventory_and_sku(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $variant = app(ProductInventoryService::class)->createVariant($asset, ['sku' => 'THRESHOLD-1', 'inventory_mode' => 'stocked']);
        $variant->forceFill(['on_hand' => 8, 'reserved_quantity' => 2])->save();
        $this->actingAs($this->inventoryAdmin())->patch("/admin/assets/{$asset->id}/inventory/variants/{$variant->id}/threshold", ['low_stock_threshold' => 4])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('product_variants', ['id' => $variant->id, 'sku' => 'THRESHOLD-1', 'on_hand' => 8, 'reserved_quantity' => 2, 'low_stock_threshold' => 4]);
    }

    public function test_low_stock_alert_is_sent_once_until_recovery_is_observed(): void
    {
        config(['inventory.low_stock_notifications' => true, 'inventory.low_stock_email' => false]);
        $admin = $this->inventoryAdmin();
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $variant = app(ProductInventoryService::class)->createVariant($asset, ['sku' => 'ALERT-1', 'inventory_mode' => 'stocked', 'low_stock_threshold' => 3]);
        $variant->forceFill(['on_hand' => 5, 'reserved_quantity' => 3])->save();
        $service = app(\App\Services\InventoryLowStockAlerts::class);
        $this->assertSame(1, $service->run());
        $this->assertSame(0, $service->run());
        $this->assertSame(1, $admin->notifications()->count());
        $variant->forceFill(['reserved_quantity' => 0])->save();
        $this->assertSame(0, $service->run());
        $variant->forceFill(['reserved_quantity' => 3])->save();
        $this->assertSame(1, $service->run());
        $this->assertSame(2, $admin->notifications()->count());
    }
    public function test_inventory_dashboard_sorts_available_stock_and_resets_filters(): void
    {
        $service = app(ProductInventoryService::class);
        foreach ([['SORT-A', 9, 8], ['SORT-B', 5, 0]] as [$sku, $hand, $reserved]) {
            $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
            $variant = $service->createVariant($asset, ['sku' => $sku, 'inventory_mode' => 'stocked']);
            $variant->forceFill(['on_hand' => $hand, 'reserved_quantity' => $reserved])->save();
        }
        $this->actingAs($this->inventoryAdmin());
        $this->get('/admin/assets/inventory?search=SORT-&sort=available&direction=desc')->assertOk()->assertInertia(fn ($page) => $page->has('variants.data', 2)->where('variants.data.0.sku', 'SORT-B')->where('variants.data.1.sku', 'SORT-A')->where('filters.sort', 'available')->where('filters.direction', 'desc'));
        $this->get('/admin/assets/inventory?search=SORT-&sort=available&direction=asc')->assertOk()->assertInertia(fn ($page) => $page->where('variants.data.0.sku', 'SORT-A'));
        $this->get('/admin/assets/inventory')->assertOk()->assertInertia(fn ($page) => $page->has('variants.data', 2)->where('variants.data.0.sku', 'SORT-A'));
        $this->get('/admin/assets/inventory?sort=invalid')->assertSessionHasErrors('sort');
        $this->get('/admin/assets/inventory?direction=invalid')->assertSessionHasErrors('direction');
    }
}

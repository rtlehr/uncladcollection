<?php

namespace Tests\Feature\Admin;

use App\Models\Asset;
use App\Models\AssetFile;
use App\Models\AssetOffering;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductDuplicationTest extends TestCase
{
    private function administrator(): User
    {
        $user = User::factory()->create();
        foreach (['view_admin', 'manage_images'] as $name) {
            $permission = Permission::firstOrCreate(['name' => $name], ['label' => $name, 'group_name' => 'Assets', 'is_system' => true, 'is_locked' => false]);
            $user->permissions()->syncWithoutDetaching([$permission->id]);
        }
        return $user;
    }

    private function duplicationOptions(array $overrides = []): array
    {
        return array_replace(['title' => 'Copied product', 'description' => true, 'classification' => true, 'keywords' => true, 'previews' => true, 'deliverables' => true, 'pricing' => true, 'configuration' => true], $overrides);
    }

    public function test_duplicate_remaps_files_offerings_and_rules_without_copying_sales(): void
    {
        Storage::fake('public');
        Bus::fake([\App\Jobs\ProcessAssetFile::class]);
        $source = Asset::factory()->published()->create(['purchases_count' => 12, 'is_featured' => true, 'description_html' => '<p>Original</p>', 'product_specifications' => 'Material: Cotton']);
        $preview = AssetFile::factory()->preview()->for($source)->create(['caption' => 'Front', 'alt_text' => 'Front of shirt']);
        $download = AssetFile::factory()->for($source)->create();
        Storage::disk('public')->put($preview->path, 'preview');
        Storage::disk('public')->put($download->path, 'download');
        $source->update(['primary_preview_file_id' => $preview->id]);
        $offering = AssetOffering::factory()->for($source)->create();
        $offering->files()->attach($download->id, ['sort_order' => 10]);
        $group = $source->configurationGroups()->create(['name' => 'Size', 'code' => 'size', 'display_type' => 'select']);
        $value = $group->values()->create(['label' => 'Large', 'value' => 'large']);
        $value->rules()->create(['asset_offering_id' => $offering->id, 'rule_type' => 'fixed_adjustment', 'amount_cents' => 250]);
        $source->pricingTiers()->create(['asset_offering_id' => $offering->id, 'minimum_quantity' => 2, 'pricing_type' => 'fixed_unit_price', 'unit_price_cents' => 800, 'currency' => 'USD']);
        $this->actingAs($this->administrator())->post("/admin/assets/{$source->id}/duplicate-product", $this->duplicationOptions())->assertSessionHasNoErrors()->assertRedirect();
        $copy = Asset::where('title', 'Copied product')->firstOrFail();
        $this->assertSame('draft', $copy->status->value);
        $this->assertFalse($copy->is_active);
        $this->assertFalse($copy->is_featured);
        $this->assertSame(0, $copy->purchases_count);
        $this->assertNotSame($source->uuid, $copy->uuid);
        $this->assertNotSame($preview->id, $copy->primary_preview_file_id);
        $this->assertSame('<p>Original</p>', $copy->description_html);
        $this->assertSame('Material: Cotton', $copy->product_specifications);
        $this->assertSame('Front', $copy->primaryPreviewFile->caption);
        $this->assertSame('Front of shirt', $copy->primaryPreviewFile->alt_text);
        $newOffering = $copy->offerings()->firstOrFail();
        $newDownload = $newOffering->files()->firstOrFail();
        $this->assertSame($copy->id, $newDownload->asset_id);
        $this->assertNotSame($download->path, $newDownload->path);
        $this->assertSame('download', Storage::disk('public')->get($newDownload->path));
        $this->assertSame($newOffering->id, $copy->pricingTiers()->firstOrFail()->asset_offering_id);
        $newGroup = $copy->configurationGroups()->firstOrFail();
        $this->assertNotSame($group->id, $newGroup->id);
        $this->assertSame($newOffering->id, $newGroup->values()->firstOrFail()->rules()->firstOrFail()->asset_offering_id);
        Storage::disk('public')->delete($newDownload->path);
        Storage::disk('public')->assertExists($download->path);
        $this->assertSame(12, $source->fresh()->purchases_count);
    }

    public function test_selective_copy_omits_unselected_content(): void
    {
        $source = Asset::factory()->create(['description_html' => '<p>Original</p>', 'product_specifications' => 'Material: Cotton']);
        AssetFile::factory()->for($source)->create();
        AssetOffering::factory()->for($source)->create();
        $this->actingAs($this->administrator())->post("/admin/assets/{$source->id}/duplicate-product", $this->duplicationOptions(['description' => false, 'previews' => false, 'deliverables' => false, 'pricing' => false]))->assertSessionHasNoErrors()->assertRedirect();
        $copy = Asset::where('title', 'Copied product')->firstOrFail();
        $this->assertNull($copy->description);
        $this->assertNull($copy->description_html);
        $this->assertNull($copy->product_specifications);
        $this->assertSame(0, $copy->files()->count());
        $this->assertSame(0, $copy->offerings()->count());
    }

    public function test_missing_source_file_rolls_back_copy(): void
    {
        Storage::fake('public');
        $source = Asset::factory()->create();
        $preview = AssetFile::factory()->preview()->for($source)->create(['sort_order' => 1]);
        Storage::disk('public')->put($preview->path, 'preview');
        AssetFile::factory()->for($source)->create(['sort_order' => 2]);
        $this->actingAs($this->administrator())->post("/admin/assets/{$source->id}/duplicate-product", $this->duplicationOptions())->assertSessionHasErrors('title');
        $this->assertDatabaseMissing('assets', ['title' => 'Copied product']);
        $this->assertSame([$preview->path], Storage::disk('public')->allFiles());
    }

    public function test_simple_price_changes_only_the_selected_physical_offering(): void
    {
        $source = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $offering = AssetOffering::factory()->for($source)->create(['price_override_cents' => 2499]);
        $tier = $source->pricingTiers()->create(['asset_offering_id' => $offering->id, 'minimum_quantity' => 2, 'pricing_type' => 'fixed_unit_price', 'unit_price_cents' => 2000, 'currency' => 'USD']);
        $admin = $this->administrator();
        $this->actingAs($admin)->patch("/admin/assets/{$source->id}/product-price", ['price_cents' => 2999])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(2999, $offering->fresh()->price_override_cents);
        $this->assertSame(2000, $tier->fresh()->unit_price_cents);
        $source->update(['fulfillment_type' => 'digital']);
        $this->patch("/admin/assets/{$source->id}/product-price", ['price_cents' => 3999])->assertSessionHasErrors('price_cents');
        $this->assertSame(2999, $offering->fresh()->price_override_cents);
    }

    public function test_duplicate_requires_asset_management_permission(): void
    {
        $source = Asset::factory()->create();
        $this->actingAs(User::factory()->create())->post("/admin/assets/{$source->id}/duplicate-product", $this->duplicationOptions())->assertForbidden();
        $this->assertDatabaseMissing('assets', ['title' => 'Copied product']);
    }
}

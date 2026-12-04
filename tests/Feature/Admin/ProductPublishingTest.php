<?php

namespace Tests\Feature\Admin;

use App\Enums\AssetFileProcessingStatus;
use App\Models\Asset;
use App\Models\AssetFile;
use App\Models\AssetOffering;
use App\Models\Permission;
use App\Models\User;
use App\Services\ProductPublishingService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductPublishingTest extends TestCase
{
    private function publishingAdmin(): User
    {
        $user = User::factory()->create();
        foreach (['view_admin', 'manage_images'] as $name) {
            $permission = Permission::firstOrCreate(['name' => $name], ['label' => $name, 'group_name' => 'Assets', 'is_system' => true, 'is_locked' => false]);
            $user->permissions()->syncWithoutDetaching([$permission->id]);
        }
        return $user;
    }

    private function readyPhysicalProduct(): Asset
    {
        Storage::fake('public');
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical', 'collects_shipping_address' => true, 'shipping_address_required' => true, 'is_active' => false]);
        $file = AssetFile::factory()->preview()->for($asset)->create();
        Storage::disk($file->disk)->put($file->path, 'test preview');
        $asset->update(['primary_preview_file_id' => $file->id]);
        AssetOffering::factory()->for($asset)->create(['price_override_cents' => 2499]);
        return $asset->fresh();
    }

    public function test_incomplete_product_cannot_be_published(): void
    {
        $asset = Asset::factory()->create();
        $this->actingAs($this->publishingAdmin())->post("/admin/assets/{$asset->id}/publish-product")->assertSessionHasErrors('status');
        $this->assertSame('draft', $asset->fresh()->status->value);
    }

    public function test_ready_physical_product_can_be_published(): void
    {
        $asset = $this->readyPhysicalProduct();
        $this->assertTrue(app(ProductPublishingService::class)->summarize($asset)['ready']);
        $this->actingAs($this->publishingAdmin())->post("/admin/assets/{$asset->id}/publish-product")->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('published', $asset->fresh()->status->value);
        $this->assertTrue($asset->fresh()->is_active);
        $this->assertNotNull($asset->fresh()->published_at);
    }

    public function test_advanced_editor_cannot_bypass_readiness_checks(): void
    {
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $this->actingAs($this->publishingAdmin())->put("/admin/assets/{$asset->id}", [
            'title' => $asset->title, 'asset_type' => $asset->asset_type->value,
            'status' => 'published', 'sort_order' => 0, 'is_active' => true, 'fulfillment_type' => 'physical',
        ])->assertSessionHasErrors('status');
        $this->assertSame('draft', $asset->fresh()->status->value);
    }

    public function test_digital_delivery_requires_ready_included_files(): void
    {
        $asset = $this->readyPhysicalProduct();
        $asset->update(['fulfillment_type' => 'hybrid']);
        $service = app(ProductPublishingService::class);
        $this->assertFalse($service->summarize($asset)['ready']);
        $file = AssetFile::factory()->for($asset)->create(['processing_status' => AssetFileProcessingStatus::Pending]);
        Storage::disk($file->disk)->put($file->path, 'test download');
        $asset->offerings()->firstOrFail()->files()->attach($file->id);
        $this->assertFalse($service->summarize($asset)['ready']);
        $file->update(['processing_status' => AssetFileProcessingStatus::Ready]);
        $this->assertTrue($service->summarize($asset)['ready']);
    }

    public function test_unauthorized_user_cannot_publish(): void
    {
        $asset = $this->readyPhysicalProduct();
        $this->actingAs(User::factory()->create())->post("/admin/assets/{$asset->id}/publish-product")->assertForbidden();
        $this->assertSame('draft', $asset->fresh()->status->value);
    }
}

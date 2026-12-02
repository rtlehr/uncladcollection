<?php

namespace Tests\Feature\Admin;

use App\Models\Asset;
use App\Models\LicenseType;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductWizardTest extends TestCase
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

    public function test_physical_wizard_creates_draft_with_price_and_no_downloads(): void
    {
        Storage::fake('asset-files');
        Bus::fake([\App\Jobs\ProcessAssetFile::class]);
        $this->actingAs($this->administrator())->post('/admin/assets/product-wizard', [
            'title' => 'Wizard Shirt', 'fulfillment_type' => 'physical', 'price_cents' => 2499,
            'files' => [UploadedFile::fake()->image('preview.jpg')], 'allows_quantity' => true,
            'status' => 'published', 'shipping_address_required' => false,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $asset = Asset::where('title', 'Wizard Shirt')->firstOrFail();
        $this->assertSame('draft', $asset->status->value);
        $this->assertTrue($asset->shipping_address_required);
        $this->assertSame(2499, $asset->offerings()->firstOrFail()->price_override_cents);
        $this->assertCount(0, $asset->offerings()->firstOrFail()->includedFiles());
        $this->assertFalse($asset->primaryPreviewFile->is_downloadable);
    }

    public function test_digital_and_hybrid_drafts_include_only_deliverables(): void
    {
        Storage::fake('asset-files');
        Bus::fake([\App\Jobs\ProcessAssetFile::class]);
        $license = LicenseType::factory()->create();
        foreach (['digital', 'hybrid'] as $type) {
            $this->actingAs($this->administrator())->post('/admin/assets/product-wizard', [
                'title' => 'Wizard '.$type, 'fulfillment_type' => $type, 'price_cents' => 1999,
                'license_type_id' => $license->id, 'files' => [UploadedFile::fake()->image('preview.jpg'), UploadedFile::fake()->image('download.jpg')],
            ])->assertSessionHasNoErrors()->assertRedirect();
            $asset = Asset::where('title', 'Wizard '.$type)->firstOrFail();
            $this->assertSame($type === 'hybrid', $asset->shipping_address_required);
            $this->assertSame('draft', $asset->status->value);
            $this->assertSame(['download.jpg'], $asset->offerings()->firstOrFail()->includedFiles()->pluck('original_filename')->all());
        }
    }

    public function test_multiple_product_previews_are_not_included_in_digital_deliverables(): void
    {
        Storage::fake('asset-files');
        Bus::fake([\App\Jobs\ProcessAssetFile::class]);
        $license = LicenseType::factory()->create();
        $this->actingAs($this->administrator())->post('/admin/assets/product-wizard', [
            'title' => 'Gallery product', 'fulfillment_type' => 'hybrid', 'price_cents' => 2499,
            'license_type_id' => $license->id, 'preview_count' => 2,
            'description_html' => '<p><strong>Quality</strong><img src="https://example.com/a.jpg" onerror="alert(1)"><a href="javascript:alert(1)">Bad</a></p>',
            'product_specifications' => 'Material: Cotton',
            'files' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.jpg'), UploadedFile::fake()->image('download.jpg')],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $asset = Asset::where('title', 'Gallery product')->firstOrFail();
        $this->assertSame('front.jpg', $asset->primaryPreviewFile->original_filename);
        $this->assertCount(2, $asset->activeFiles()->where('is_downloadable', false)->get());
        $this->assertSame(['download.jpg'], $asset->offerings()->firstOrFail()->includedFiles()->pluck('original_filename')->all());
        $this->assertStringContainsString('<strong>Quality</strong>', $asset->description_html);
        $this->assertStringNotContainsString('<img', $asset->description_html);
        $this->assertStringNotContainsString('javascript:', $asset->description_html);
        $this->assertSame('Material: Cotton', $asset->product_specifications);
    }

    public function test_product_gallery_upload_forces_non_downloadable_previews_and_saves_photo_metadata(): void
    {
        Storage::fake('asset-files');
        Bus::fake([\App\Jobs\ProcessAssetFile::class]);
        $asset = Asset::factory()->create(['fulfillment_type' => 'physical']);
        $this->actingAs($this->administrator())->post("/admin/assets/{$asset->id}/files", [
            'product_images' => true, 'files' => [UploadedFile::fake()->image('back.jpg')],
            'file_roles' => ['supplemental'], 'file_downloadable' => [true],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $file = $asset->activeFiles()->firstOrFail();
        $this->assertSame('preview', $file->role->value);
        $this->assertFalse($file->is_downloadable);
        $this->patch("/admin/assets/{$asset->id}/files/{$file->id}", [
            'role' => 'preview', 'is_downloadable' => false, 'is_active' => true, 'primary_preview' => true,
            'caption' => 'Back view', 'alt_text' => 'Back of shirt',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('Back view', $file->fresh()->caption);
        $this->assertSame('Back of shirt', $file->fresh()->alt_text);
        $this->assertSame($file->id, $asset->fresh()->primary_preview_file_id);
    }

    public function test_missing_digital_deliverable_is_rejected(): void
    {
        $license = LicenseType::factory()->create();
        $this->actingAs($this->administrator())->post('/admin/assets/product-wizard', [
            'title' => 'Missing download', 'fulfillment_type' => 'digital', 'price_cents' => 499,
            'license_type_id' => $license->id, 'files' => [UploadedFile::fake()->image('preview.jpg')],
        ])->assertSessionHasErrors('files');
        $this->assertDatabaseMissing('assets', ['title' => 'Missing download']);
    }
}

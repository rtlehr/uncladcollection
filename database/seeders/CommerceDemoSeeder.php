<?php

namespace Database\Seeders;

use App\Enums\AssetFileProcessingStatus;
use App\Enums\AssetFileRole;
use App\Enums\AssetFileScanStatus;
use App\Enums\AssetFulfillmentType;
use App\Enums\AssetMediaType;
use App\Enums\AssetStatus;
use App\Enums\AssetType;
use App\Models\Asset;
use App\Models\LicenseType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CommerceDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Commerce demo products are restricted to local and testing environments.');
        }

        $definitions = [
            ['digital-photo', 'Digital Photo', AssetFulfillmentType::Digital, 499],
            ['physical-print', 'Physical Photo Print', AssetFulfillmentType::Physical, 1499],
            ['hybrid-print', 'Photo Print + Digital Download', AssetFulfillmentType::Hybrid, 1999],
        ];

        // Check all fixtures before writing any database records.
        foreach (['coastal-morning-preview.jpg', 'coastal-morning-highres.jpg'] as $fixture) {
            if (! is_readable(database_path('seeders/assets/'.$fixture))) {
                throw new RuntimeException("Missing commerce demo fixture: {$fixture}");
            }
        }

        foreach ($definitions as [$key, $title, $type, $price]) {
            $slug = 'commerce-demo-'.$key;
            if (Asset::withTrashed()->where('slug', $slug)->exists()) {
                $this->command?->warn("Skipped existing product: {$slug} (including archived products).");
                continue;
            }

            DB::transaction(function () use ($slug, $title, $type, $price): void {
                $ships = $type->requiresShipment();
                $digital = $type !== AssetFulfillmentType::Physical;
                $license = LicenseType::firstOrCreate(['slug' => $digital ? 'commerce-demo-personal-use' : 'commerce-demo-physical-purchase'], [
                    'name' => $digital ? 'Demo Personal Use' : 'Demo Physical Purchase',
                    'description' => 'Development-only purchase configuration.',
                    'price_cents' => 0, 'currency' => 'USD', 'is_active' => true,
                    'download_limit' => $digital ? 5 : null, 'sort_order' => 990,
                    'usage_terms' => $digital ? 'Sample download for local testing only.' : 'Physical merchandise only; no digital download included.',
                ]);
                if (! $license->is_active) {
                    throw new RuntimeException('The existing demo license type is inactive. Enable it before seeding.');
                }
                $asset = Asset::create([
                    'slug' => $slug, 'title' => '[DEMO] '.$title,
                    'description' => 'Development-only checkout and fulfillment sample. Not for production sale.',
                    'asset_type' => $ships ? AssetType::Product : AssetType::Image,
                    'status' => AssetStatus::Published, 'is_active' => true,
                    'is_featured' => false, 'published_at' => now()->subMinute(),
                    'allows_quantity' => $ships, 'fulfillment_type' => $type,
                    'collects_shipping_address' => $ships, 'shipping_address_required' => $ships,
                    'metadata' => ['development_seed' => true, 'seed_version' => 'commerce-10a'],
                ]);
                $preview = $this->file($asset, 'coastal-morning-preview.jpg', AssetFileRole::Preview, false, 10);
                $download = $digital ? $this->file($asset, 'coastal-morning-highres.jpg', AssetFileRole::HighResolution, true, 20) : null;
                $offering = $asset->offerings()->create([
                    'license_type_id' => $license->id, 'name' => $title,
                    'description' => $digital ? 'Includes the sample digital photo.' : 'Physical print only.',
                    'price_cents' => $price, 'price_override_cents' => $price,
                    'image_units' => 0, 'video_units' => 0, 'currency' => 'USD',
                    'download_limit' => $digital ? 5 : null, 'include_all_active_files' => false,
                    'is_active' => true, 'sort_order' => 10,
                    'metadata' => ['development_seed' => true],
                ]);
                if ($download) {
                    $offering->files()->attach($download->id, ['sort_order' => 10]);
                }
                $asset->unsetRelation('activeFiles');
                $asset->update(['primary_preview_file_id' => $preview->id]);
            });
            $this->command?->info("Created product: {$slug}");
        }
    }

    protected function file(Asset $asset, string $fixture, AssetFileRole $role, bool $downloadable, int $sort)
    {
        $source = database_path('seeders/assets/'.$fixture);
        $directory = 'assets/development/'.$asset->uuid.'/'.$role->value;
        $contents = file_get_contents($source);
        if ($contents === false || ! Storage::disk('asset-files')->put($directory.'/'.$fixture, $contents)) {
            throw new RuntimeException("Unable to store demo fixture: {$fixture}");
        }
        [$width, $height] = getimagesize($source);

        return $asset->files()->create([
            'role' => $role, 'media_type' => AssetMediaType::Image,
            'disk' => 'asset-files', 'directory' => $directory,
            'stored_filename' => $fixture, 'original_filename' => $fixture,
            'extension' => 'jpg', 'mime_type' => 'image/jpeg',
            'size_bytes' => strlen($contents), 'checksum_sha256' => hash('sha256', $contents),
            'width' => $width, 'height' => $height, 'sort_order' => $sort,
            'processing_status' => AssetFileProcessingStatus::Ready,
            'virus_scan_status' => AssetFileScanStatus::Clean,
            'is_downloadable' => $downloadable, 'is_active' => true, 'is_legacy' => false,
            'metadata' => ['development_seed' => true],
        ]);
    }
}

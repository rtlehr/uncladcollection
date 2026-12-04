<?php

namespace App\Services;

use App\Enums\AssetStatus;
use App\Enums\AssetFileProcessingStatus;
use App\Enums\AssetFileScanStatus;
use App\Jobs\ProcessAssetFile;
use App\Models\Asset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProductDuplicationService
{
    public function duplicate(Asset $source, string $title, array $options): Asset
    {
        $paths = [];
        $jobs = [];
        $copyPath = function (string $disk, string $from, string $to) use (&$paths): void {
            $storage = Storage::disk($disk);
            if (! $storage->exists($from)) {
                throw ValidationException::withMessages(['title' => 'A selected source file is missing. Repair the original or omit that file category.']);
            }
            $paths[] = [$disk, $to];
            if (! $storage->copy($from, $to)) {
                throw ValidationException::withMessages(['title' => 'A selected product file could not be copied.']);
            }
        };
        try {
            $product = DB::transaction(function () use ($source, $title, $options, $copyPath, &$jobs): Asset {
                $source = Asset::query()->lockForUpdate()->findOrFail($source->id);
                $copy = $source->replicate(['inventory_group_ids', 'uuid', 'slug', 'legacy_image_id', 'primary_preview_file_id', 'poster_file_id', 'presentation_images', 'metadata', 'published_at', 'downloads_count', 'favorites_count', 'purchases_count', 'views_count', 'trending_boost', 'is_featured']);
                $copy->fill([
                    'title' => $title, 'slug' => Str::limit(Str::slug($title) ?: 'product', 210, '').'-'.Str::uuid(), 'status' => AssetStatus::Draft, 'is_active' => false,
                    'is_featured' => false, 'downloads_count' => 0, 'favorites_count' => 0,
                    'purchases_count' => 0, 'views_count' => 0, 'trending_boost' => 0,
                    'published_at' => null, 'seo_title' => null, 'seo_description' => null,
                ]);
                if (! $options['description']) {
                    $copy->description = null;
                    $copy->description_html = null;
                    $copy->product_specifications = null;
                }
                if (! $options['classification']) $copy->collection_id = null;
                if (! $options['keywords']) $copy->keywords = [];
                $copy->save();
                if ($options['classification']) $copy->categories()->sync($source->categories()->pluck('categories.id'));
                if ($options['keywords']) $copy->tags()->sync($source->tags()->pluck('tags.id'));

                $files = [];
                foreach ($source->activeFiles()->get() as $file) {
                    if (! $options[$file->is_downloadable ? 'deliverables' : 'previews']) continue;
                    $directory = 'assets/'.$copy->uuid.'/duplicated';
                    $filename = Str::uuid().'.'.$file->extension;
                    $copyPath($file->disk, $file->path, $directory.'/'.$filename);
                    $new = $file->replicate(['uuid', 'metadata']);
                    $new->fill(['asset_id' => $copy->id, 'directory' => $directory, 'stored_filename' => $filename,
                        'is_legacy' => false, 'processing_status' => AssetFileProcessingStatus::Pending,
                        'virus_scan_status' => AssetFileScanStatus::Pending]);
                    $new->save();
                    $files[$file->id] = $new->id;
                    $jobs[] = $new->id;
                }
                foreach ($source->fileRelationships()->get() as $relationship) {
                    if (! isset($files[$relationship->source_asset_file_id], $files[$relationship->target_asset_file_id])) continue;
                    $new = $relationship->replicate(['metadata']);
                    $new->fill(['asset_id' => $copy->id, 'source_asset_file_id' => $files[$relationship->source_asset_file_id], 'target_asset_file_id' => $files[$relationship->target_asset_file_id]]);
                    $new->save();
                }
                $copy->primary_preview_file_id = $files[$source->primary_preview_file_id] ?? null;
                $copy->poster_file_id = $files[$source->poster_file_id] ?? null;
                $marketplace = data_get($source->presentation_images, 'marketplace');
                if ($options['previews'] && is_array($marketplace) && ! empty($marketplace['path'])) {
                    $disk = $marketplace['disk'] ?? 'public';
                    $path = 'assets/'.$copy->uuid.'/presentation/marketplace/'.Str::uuid().'-'.basename($marketplace['path']);
                    $copyPath($disk, $marketplace['path'], $path);
                    $marketplace['path'] = $path;
                    $marketplace['source_asset_file_id'] = $files[$marketplace['source_asset_file_id'] ?? 0] ?? null;
                    $copy->presentation_images = ['marketplace' => $marketplace];
                }
                $offerings = [];
                if ($options['pricing']) {
                    foreach ($source->offerings()->get() as $offering) {
                        $new = $offering->replicate(['metadata']);
                        $new->asset_id = $copy->id;
                        $new->save();
                        $offerings[$offering->id] = $new->id;
                        foreach ($offering->files()->get() as $file) {
                            if (isset($files[$file->id])) $new->files()->attach($files[$file->id], ['sort_order' => $file->pivot->sort_order]);
                        }
                    }
                    foreach ($source->pricingTiers()->get() as $tier) {
                        if ($tier->asset_offering_id !== null && ! isset($offerings[$tier->asset_offering_id])) continue;
                        $new = $tier->replicate(['metadata']);
                        $new->fill(['asset_id' => $copy->id, 'asset_offering_id' => $offerings[$tier->asset_offering_id] ?? null]);
                        $new->save();
                    }
                }
                if ($options['configuration']) {
                    foreach ($source->configurationGroups()->with('values.rules')->get() as $group) {
                        $newGroup = $group->replicate(['metadata']);
                        $newGroup->asset_id = $copy->id;
                        $newGroup->save();
                        foreach ($group->values as $value) {
                            $newValue = $value->replicate(['metadata']);
                            $newValue->asset_configuration_group_id = $newGroup->id;
                            $newValue->save();
                            foreach ($value->rules as $rule) {
                                if ($rule->asset_offering_id !== null && ! isset($offerings[$rule->asset_offering_id])) continue;
                                $newRule = $rule->replicate(['metadata']);
                                $newRule->fill(['asset_configuration_value_id' => $newValue->id, 'asset_offering_id' => $offerings[$rule->asset_offering_id] ?? null]);
                                $newRule->save();
                            }
                        }
                    }
                }
                $copy->unsetRelations();
                $copy->save();
                return $copy;
            });
        } catch (Throwable $exception) {
            foreach ($paths as [$disk, $path]) {
                try { Storage::disk($disk)->delete($path); } catch (Throwable $cleanupError) { report($cleanupError); }
            }
            throw $exception;
        }
        foreach ($jobs as $id) ProcessAssetFile::dispatch($id)->afterCommit();
        return $product;
    }
}

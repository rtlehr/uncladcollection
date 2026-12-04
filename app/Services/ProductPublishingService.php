<?php

namespace App\Services;

use App\Commerce\Pricing\DynamicLicensePriceCalculator;
use App\Enums\AssetFileScanStatus;
use App\Enums\AssetFulfillmentType;
use App\Models\Asset;
use App\Models\AssetFile;
use Illuminate\Validation\ValidationException;

class ProductPublishingService
{
    public function summarize(Asset $asset): array
    {
        $files = $asset->activeFiles()->get();
        $offerings = $asset->offerings()->where('is_active', true)->with('licenseType')->get();
        $physical = $asset->fulfillment_type === AssetFulfillmentType::Physical;
        $shipping = $asset->fulfillment_type->requiresShipment();
        $preview = $files->firstWhere('id', $asset->primary_preview_file_id);
        $ready = fn (AssetFile $file) => $file->isReady() && $file->exists() && in_array($file->virus_scan_status, [AssetFileScanStatus::Clean, AssetFileScanStatus::NotRequired], true);
        $checks = [];
        $add = function (string $label, bool $complete, string $section, bool $required = true) use (&$checks): void {
            $checks[] = compact('label', 'complete', 'section', 'required');
        };
        $add('Product name', filled(trim((string) $asset->title)), 'asset-overview');
        $add('Product description', filled($asset->description) || filled(trim(strip_tags((string) $asset->description_html))), 'asset-overview', false);
        $add('Primary product preview', $preview !== null && app(AssetMediaPresentationService::class)->canPreview($preview) && in_array($preview->media_type->value, ['image', 'vector', 'video'], true), 'asset-presentation');
        $add('Active files present, processed and scanned', $files->isNotEmpty() && $files->every($ready), 'asset-files');
        $add('Active purchase offering and license configuration', $offerings->isNotEmpty() && $offerings->every(fn ($offering) => $offering->licenseType?->is_active === true), 'asset-offerings');
        $add('Valid selling price and currency', $offerings->isNotEmpty() && $offerings->every(fn ($offering) => $offering->licenseType !== null && preg_match('/^[A-Z]{3}$/', strtoupper((string) $offering->currency)) === 1 && app(DynamicLicensePriceCalculator::class)->calculate($offering)['final_price_cents'] > 0), 'asset-offerings');
        if ($shipping) {
            $add('Required shipping address', $asset->collects_shipping_address && $asset->shipping_address_required, 'asset-overview');
        }
        if (! $physical) {
            $add('Digital deliverables included in every active offering', $offerings->isNotEmpty() && $offerings->every(function ($offering) use ($ready, $asset) {
                $included = $offering->includedFiles();
                return $offering->licenseType?->slug !== 'physical-product-purchase' && $included->isNotEmpty() && $included->every(fn ($file) => $file->asset_id === $asset->id && $ready($file));
            }), 'asset-offerings');
        } else {
            $add('Physical offerings exclude digital downloads', $offerings->every(fn ($offering) => $offering->includedFiles()->isEmpty()), 'asset-offerings');
        }
        $add('Required product options have selectable values or valid input ranges', $asset->activeConfigurationGroups()->with('activeValues')->get()->every(fn ($group) => (! $group->is_required || ! $group->display_type->usesValues() || $group->activeValues->isNotEmpty()) && ($group->minimum_value === null || $group->maximum_value === null || (float) $group->minimum_value <= (float) $group->maximum_value) && ($group->step_value === null || (float) $group->step_value > 0)), 'asset-configuration');
        $inventory = app(ProductAvailabilityService::class)->catalog($asset);
        if ($inventory['tracked']) {
            $add('Inventory combinations valid and at least one active SKU', $inventory['valid'] && collect($inventory['variants'])->contains('active', true), 'asset-inventory');
        }
        $add('Preview alternative text', filled($preview?->alt_text) || filled($asset->alt_text), 'asset-presentation', false);
        return ['ready' => collect($checks)->where('required', true)->every(fn ($check) => $check['complete']), 'checks' => $checks];
    }

    public function assertReady(Asset $asset): void
    {
        $failed = collect($this->summarize($asset)['checks'])->filter(fn ($check) => $check['required'] && ! $check['complete'])->pluck('label');
        if ($failed->isNotEmpty()) {
            throw ValidationException::withMessages(['status' => 'Publishing requires: '.$failed->implode('; ').'.']);
        }
    }
}

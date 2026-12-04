<?php
namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LocalPickupService
{
    public function eligible(Collection $items): bool
    {
        $physical = $items->filter(fn ($item) => $item->asset?->fulfillment_type?->requiresShipment());
        return config('shipping.pickup_enabled') && (config('shipping.enabled') || ! config('shipping.preview_enabled')) && $physical->isNotEmpty() && $physical->every(fn ($item) => (bool) $item->asset->pickup_enabled);
    }

    public function locations(Collection $items): Collection
    {
        return $this->eligible($items) ? DB::table('pickup_locations')->where('is_active', true)->orderBy('name')->get(['id','name','address','hours','instructions']) : collect();
    }

    public function snapshot(Collection $items, int $id): array
    {
        if (! $this->eligible($items)) throw ValidationException::withMessages(['pickup_location_id' => 'Local pickup is not available for all physical products in this cart.']);
        $location = DB::table('pickup_locations')->where('id', $id)->where('is_active', true)->lockForUpdate()->first();
        if (! $location) throw ValidationException::withMessages(['pickup_location_id' => 'Select an available pickup location.']);
        return ['code'=>'local_pickup','name'=>'Local pickup','cost_cents'=>0,'pickup'=>['id'=>$location->id,'name'=>$location->name,'address'=>$location->address,'hours'=>$location->hours,'instructions'=>$location->instructions]];
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShippingQuoteService
{
    public function quote(Collection $items, string $region): array
    {
        $physical = $items->filter(fn ($item) => $item->asset?->fulfillment_type?->requiresShipment());
        if ($physical->isEmpty()) return [];
        $state = strtoupper(trim($region));
        $names = ['Alabama','Alaska','Arizona','Arkansas','California','Colorado','Connecticut','Delaware','District of Columbia','Florida','Georgia','Hawaii','Idaho','Illinois','Indiana','Iowa','Kansas','Kentucky','Louisiana','Maine','Maryland','Massachusetts','Michigan','Minnesota','Mississippi','Missouri','Montana','Nebraska','Nevada','New Hampshire','New Jersey','New Mexico','New York','North Carolina','North Dakota','Ohio','Oklahoma','Oregon','Pennsylvania','Rhode Island','South Carolina','South Dakota','Tennessee','Texas','Utah','Vermont','Virginia','Washington','West Virginia','Wisconsin','Wyoming'];
        $map = array_combine(array_map('strtoupper', $names), ShippingConfigurationService::STATES);
        $state = $map[$state] ?? $state;
        $zone = DB::table('shipping_zone_states')->join('shipping_zones','shipping_zones.id','=','shipping_zone_states.shipping_zone_id')->where('state_code',$state)->where('shipping_zones.is_active',true)->value('shipping_zones.id');
        if (!$zone) $this->fail('Shipping is unavailable for your selected state. Choose another address or contact support.');
        if ($items->contains(fn ($item) => strtoupper($item->currency) !== 'USD')) $this->fail('Shipping rates currently support USD only.');
        $groups = $physical->groupBy(fn ($item) => $item->asset->shipping_profile_id ?? 0);
        $methods = null;
        foreach ($groups as $profile => $lines) {
            if (!$profile || !DB::table('shipping_profiles')->where('id',$profile)->where('is_active',true)->exists()) $this->fail('A product does not have an active shipping profile.');
            $subtotal = (int) $lines->sum(fn ($item) => $item->line_total_cents ?? $item->price_cents);
            $quantity = (int) $lines->sum('quantity');
            $rates = DB::table('shipping_rates')->where('shipping_zone_id',$zone)->where('shipping_profile_id',$profile)->where('is_active',true)->orderBy('id')->get();
            if ($rates->isEmpty()) $this->fail('Shipping is unavailable for '.($lines->first()->asset->title ?? 'a product').' at your selected destination. Choose another address or contact support.');
            $current = [];
            foreach ($rates as $rate) {
                $cost = $rate->free_threshold_cents !== null && $subtotal >= $rate->free_threshold_cents ? 0 : (int) $rate->base_cents + $quantity * (int) $rate->per_item_cents;
                $current[$rate->method_code] = ['code'=>$rate->method_code,'name'=>$rate->name,'cost_cents'=>$cost,'min_days'=>$rate->min_business_days,'max_days'=>$rate->max_business_days];
            }
            if ($methods === null) { $methods = $current; continue; }
            foreach ($methods as $code => &$method) {
                if (!isset($current[$code])) { unset($methods[$code]); continue; }
                $other = $current[$code];
                $method['cost_cents'] += $other['cost_cents'];
                foreach (['min_days','max_days'] as $key) $method[$key] = $method[$key] === null || $other[$key] === null ? null : max($method[$key],$other[$key]);
            }
            unset($method);
        }
        if (!$methods) $this->fail('No common shipping method is available for these products.');
        $result = array_values($methods);
        usort($result, fn ($a,$b) => [$a['cost_cents'],$a['code']] <=> [$b['cost_cents'],$b['code']]);
        return $result;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['shipping'=>$message]);
    }
}

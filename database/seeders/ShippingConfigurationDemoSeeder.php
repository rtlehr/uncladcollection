<?php

namespace Database\Seeders;

use App\Services\ShippingConfigurationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ShippingConfigurationDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment(['local','testing'])) return;
        DB::transaction(function () {
            // Do not take over an installation's existing shipping configuration.
            if (DB::table('shipping_zones')->exists() || DB::table('shipping_profiles')->exists() || DB::table('shipping_rates')->exists()) return;
            $service = app(ShippingConfigurationService::class);
            $main = $service->saveZone(['name'=>'[DEMO] Contiguous US','is_active'=>true,'states'=>array_values(array_diff(ShippingConfigurationService::STATES,['AK','HI']))]);
            $remote = $service->saveZone(['name'=>'[DEMO] Alaska and Hawaii','is_active'=>true,'states'=>['AK','HI']]);
            foreach (['Artwork','Standard merchandise','Large packages'] as $name) {
                $profile = $service->saveProfile(['name'=>'[DEMO] '.$name,'description'=>'Illustrative rates only. Review before enabling checkout shipping.','is_active'=>true]);
                foreach ([$main,$remote] as $zone) {
                    foreach (['standard','expedited'] as $method) {
                        $base = ($zone === $main ? 699 : 1999) + ($name === 'Large packages' ? 1000 : 0) + ($method === 'expedited' ? 800 : 0);
                        $service->saveRate(['shipping_zone_id'=>$zone,'shipping_profile_id'=>$profile,'method_code'=>$method,'name'=>ucfirst($method).' shipping','base_cents'=>$base,'per_item_cents'=>$name==='Large packages'?500:0,'free_threshold_cents'=>$zone===$main&&$method==='standard'&&$name!=='Large packages'?7500:null,'min_business_days'=>$method==='standard'?5:2,'max_business_days'=>$method==='standard'?7:3,'is_active'=>true]);
                    }
                }
            }
        });
    }
}

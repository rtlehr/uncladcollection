<?php

namespace Tests\Feature\Admin;

use App\Models\Asset;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ShippingManagementTest extends TestCase
{
    private function admin(): User
    {
        $user = User::factory()->create();
        foreach (['view_admin','manage_images'] as $name) {
            $permission = Permission::firstOrCreate(['name'=>$name],['label'=>$name,'group_name'=>'Assets','is_system'=>true,'is_locked'=>false]);
            $user->permissions()->syncWithoutDetaching([$permission->id]);
        }
        return $user;
    }

    public function test_zone_states_are_unique_and_edits_preserve_zone_identity(): void
    {
        $url='/admin/assets/shipping/zones';
        $this->actingAs($this->admin())->post($url,['name'=>'East','states'=>['VA','MD'],'is_active'=>true])->assertSessionHasNoErrors();
        $id=DB::table('shipping_zones')->value('id');
        $this->post($url,['name'=>'Other','states'=>['VA'],'is_active'=>true])->assertSessionHasErrors('states');
        $this->put($url.'/'.$id,['name'=>'East renamed','states'=>['VA','DC'],'is_active'=>false])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('shipping_zones',['id'=>$id,'name'=>'East renamed','is_active'=>false]);
        $this->assertDatabaseMissing('shipping_zone_states',['state_code'=>'MD']);
        $this->post($url,['name'=>'Other','states'=>['DC'],'is_active'=>true])->assertSessionHasErrors('states');
        $this->post($url,['name'=>'Other','states'=>['ZZ'],'is_active'=>true])->assertSessionHasErrors('states.0');
    }

    public function test_last_state_can_be_released_and_reassigned(): void
    {
        $url='/admin/assets/shipping/zones';
        $this->actingAs($this->admin())->post($url,['name'=>'Temporary','states'=>['VA'],'is_active'=>true])->assertSessionHasNoErrors();
        $id=DB::table('shipping_zones')->where('name','Temporary')->value('id');
        $this->put($url.'/'.$id,['name'=>'Temporary','states'=>[],'is_active'=>true])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('shipping_zone_states',['state_code'=>'VA']);
        $this->assertDatabaseHas('shipping_zones',['id'=>$id]);
        $this->post($url,['name'=>'East','states'=>['VA'],'is_active'=>true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('shipping_zone_states',['state_code'=>'VA','shipping_zone_id'=>DB::table('shipping_zones')->where('name','East')->value('id')]);
    }

    public function test_zone_deletion_removes_only_its_rates_and_releases_states(): void
    {
        $this->seed(\Database\Seeders\ShippingConfigurationDemoSeeder::class);
        $id=DB::table('shipping_zone_states')->where('state_code','VA')->value('shipping_zone_id');
        $url='/admin/assets/shipping/zones/'.$id;
        $this->actingAs(User::factory()->create())->delete($url)->assertForbidden();
        $this->actingAs($this->admin())->delete($url)->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('shipping_zones',['id'=>$id]);
        $this->assertDatabaseMissing('shipping_zone_states',['state_code'=>'VA']);
        $this->assertDatabaseMissing('shipping_rates',['shipping_zone_id'=>$id]);
        $this->assertDatabaseCount('shipping_rates',6);
        $this->assertDatabaseCount('shipping_profiles',3);
    }

    public function test_rates_are_scoped_to_zone_profile_and_method_and_validate_amounts(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/assets/shipping/zones',['name'=>'US','states'=>['VA'],'is_active'=>true])->assertSessionHasNoErrors();
        $this->post('/admin/assets/shipping/profiles',['name'=>'Artwork','is_active'=>true])->assertSessionHasNoErrors();
        $url='/admin/assets/shipping/rates';
        $rate=['shipping_zone_id'=>DB::table('shipping_zones')->value('id'),'shipping_profile_id'=>DB::table('shipping_profiles')->value('id'),'name'=>'Standard','method_code'=>'standard','base_cents'=>699,'per_item_cents'=>100,'free_threshold_cents'=>7500,'min_business_days'=>3,'max_business_days'=>5,'is_active'=>true];
        $this->post($url,$rate)->assertSessionHasNoErrors();
        $id=DB::table('shipping_rates')->value('id');
        $this->post($url,$rate)->assertSessionHasErrors('method_code');
        $this->put($url.'/'.$id,array_replace($rate,['base_cents'=>-1]))->assertSessionHasErrors('base_cents');
        $this->put($url.'/'.$id,array_replace($rate,['max_business_days'=>2]))->assertSessionHasErrors('max_business_days');
        $this->put($url.'/'.$id,array_replace($rate,['base_cents'=>0,'per_item_cents'=>0]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('shipping_rates',['id'=>$id,'base_cents'=>0,'per_item_cents'=>0]);
    }

    public function test_assignments_are_restricted_to_physical_products_active_profiles_and_authorized_users(): void
    {
        $physical=Asset::factory()->create(['fulfillment_type'=>'physical']);
        $digital=Asset::factory()->create();
        $this->actingAs(User::factory()->create())->get('/admin/assets/shipping')->assertForbidden();
        $this->patch('/admin/assets/'.$physical->id.'/shipping-profile',['shipping_profile_id'=>null])->assertForbidden();
        $this->actingAs($this->admin())->post('/admin/assets/shipping/profiles',['name'=>'Artwork','is_active'=>true])->assertSessionHasNoErrors();
        $id=DB::table('shipping_profiles')->value('id');
        $this->patch('/admin/assets/'.$physical->id.'/shipping-profile',['shipping_profile_id'=>$id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets',['id'=>$physical->id,'shipping_profile_id'=>$id]);
        $this->patch('/admin/assets/'.$digital->id.'/shipping-profile',['shipping_profile_id'=>$id])->assertSessionHasErrors('shipping_profile_id');
        $this->put('/admin/assets/shipping/profiles/'.$id,['name'=>'Artwork','is_active'=>false])->assertSessionHasNoErrors();
        $this->patch('/admin/assets/'.$physical->id.'/shipping-profile',['shipping_profile_id'=>$id])->assertSessionHasErrors('shipping_profile_id');
        $this->patch('/admin/assets/'.$physical->id.'/shipping-profile',['shipping_profile_id'=>null])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets',['id'=>$physical->id,'shipping_profile_id'=>null]);
        $this->get('/admin/assets/shipping')->assertOk();
    }

    public function test_shipping_demo_is_repeatable_and_does_not_assign_products(): void
    {
        $product=Asset::factory()->create(['fulfillment_type'=>'physical']);
        $this->seed(\Database\Seeders\ShippingConfigurationDemoSeeder::class);
        $this->seed(\Database\Seeders\ShippingConfigurationDemoSeeder::class);
        $this->assertDatabaseCount('shipping_zones',2);
        $this->assertDatabaseCount('shipping_zone_states',51);
        $this->assertDatabaseCount('shipping_profiles',3);
        $this->assertDatabaseCount('shipping_rates',12);
        $this->assertDatabaseHas('assets',['id'=>$product->id,'shipping_profile_id'=>null]);
    }
    public function test_pickup_configuration_and_product_eligibility_require_permission(): void
    {
        $physical=Asset::factory()->create(['fulfillment_type'=>'physical']);
        $digital=Asset::factory()->create(['fulfillment_type'=>'digital']);
        $data=['name'=>'Studio','address'=>'Example Road','hours'=>'By appointment','is_active'=>true];
        $this->actingAs(User::factory()->create())->post('/admin/assets/pickup',$data)->assertForbidden();
        $this->actingAs($this->admin())->post('/admin/assets/pickup',$data)->assertSessionHasNoErrors();
        $id=DB::table('pickup_locations')->where('name','Studio')->value('id');
        $this->put('/admin/assets/pickup/'.$id,array_replace($data,['is_active'=>false]))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pickup_locations',['id'=>$id,'is_active'=>false]);
        $this->patch('/admin/assets/'.$physical->id.'/pickup',['pickup_enabled'=>true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assets',['id'=>$physical->id,'pickup_enabled'=>true]);
        $this->patch('/admin/assets/'.$digital->id.'/pickup',['pickup_enabled'=>true])->assertSessionHasErrors('pickup_enabled');
    }
}

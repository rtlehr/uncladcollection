<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Services\ShippingConfigurationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ShippingManagementController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['search'=>'nullable|string|max:200','asset'=>'nullable|integer|min:1']);
        $states = DB::table('shipping_zone_states')->orderBy('state_code')->get()->groupBy('shipping_zone_id');
        $zones = DB::table('shipping_zones')->orderBy('name')->get()->map(function ($zone) use ($states) {
            $zone->states = $states->get($zone->id,collect())->pluck('state_code')->values();
            return $zone;
        });
        $products = Asset::query()->whereIn('fulfillment_type',['physical','hybrid']);
        if ($search = $filters['search'] ?? null) $products->where('title','like','%'.$search.'%');
        if ($asset = $filters['asset'] ?? null) $products->whereKey($asset);
        return Inertia::render('Admin/Assets/Shipping',[
            'states'=>ShippingConfigurationService::STATES,'zones'=>$zones,
            'profiles'=>DB::table('shipping_profiles')->orderBy('name')->get(),
            'rates'=>DB::table('shipping_rates')->orderBy('shipping_zone_id')->orderBy('shipping_profile_id')->orderBy('method_code')->get(),
            'products'=>$products->orderBy('title')->orderBy('id')->paginate(25,['id','title','fulfillment_type','shipping_profile_id'])->withQueryString(),
            'filters'=>$filters,
        ]);
    }

    public function pickup(Request $request)
    {
        $search = $request->validate(['search'=>'nullable|string|max:200'])['search'] ?? '';
        return Inertia::render('Admin/Assets/Pickup', [
            'locations'=>DB::table('pickup_locations')->orderBy('name')->get(),
            'products'=>Asset::whereIn('fulfillment_type',['physical','hybrid'])->when($search,fn ($q)=>$q->where('title','like','%'.$search.'%'))->orderBy('title')->orderBy('id')->paginate(25,['id','title','pickup_enabled'])->withQueryString(),
            'search'=>$search,'enabled'=>(bool) config('shipping.pickup_enabled'),
        ]);
    }

    public function savePickup(Request $request, ?int $id = null)
    {
        $data = $request->validate(['name'=>'required|string|max:120','address'=>'required|string|max:500','hours'=>'nullable|string|max:500','instructions'=>'nullable|string|max:2000','is_active'=>'required|boolean']);
        if ($id === null) DB::table('pickup_locations')->insert([...$data,'created_at'=>now(),'updated_at'=>now()]);
        else {
            abort_unless(DB::table('pickup_locations')->where('id',$id)->exists(),404);
            DB::table('pickup_locations')->where('id',$id)->update([...$data,'updated_at'=>now()]);
        }
        return back()->with('success','Pickup location saved.');
    }

    public function assignPickup(Request $request, Asset $asset)
    {
        $data = $request->validate(['pickup_enabled'=>'required|boolean']);
        DB::transaction(function () use ($asset,$data) {
            $product = Asset::lockForUpdate()->findOrFail($asset->id);
            if (! $product->fulfillment_type->requiresShipment()) throw ValidationException::withMessages(['pickup_enabled'=>'Only physical and hybrid products support pickup.']);
            $product->pickup_enabled = $data['pickup_enabled']; $product->save();
        });
        return back()->with('success','Pickup eligibility updated.');
    }

    public function zone(Request $request, ShippingConfigurationService $service, ?int $id = null)
    {
        $service->saveZone($request->all(),$id);
        return back()->with('success','Shipping zone saved.');
    }

    public function deleteZone(ShippingConfigurationService $service, int $id)
    {
        $service->deleteZone($id);
        return back()->with('success','Shipping zone and its rates deleted. States are now unassigned.');
    }

    public function profile(Request $request, ShippingConfigurationService $service, ?int $id = null)
    {
        $service->saveProfile($request->all(),$id);
        return back()->with('success','Shipping profile saved.');
    }

    public function rate(Request $request, ShippingConfigurationService $service, ?int $id = null)
    {
        $service->saveRate($request->all(),$id);
        return back()->with('success','Shipping rate saved.');
    }

    public function assign(Request $request, Asset $asset)
    {
        $data = $request->validate(['shipping_profile_id'=>'present|nullable|integer|exists:shipping_profiles,id']);
        DB::transaction(function () use ($asset,$data) {
            $product = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            if (!$product->fulfillment_type->requiresShipment()) throw ValidationException::withMessages(['shipping_profile_id'=>'Only physical and hybrid products use shipping profiles.']);
            $profile = $data['shipping_profile_id'] ?? null;
            if ($profile !== null && !DB::table('shipping_profiles')->where('id',$profile)->where('is_active',true)->exists()) throw ValidationException::withMessages(['shipping_profile_id'=>'Select an active shipping profile.']);
            $product->shipping_profile_id = $profile;
            $product->save();
        });
        return back()->with('success','Product shipping profile saved.');
    }
}

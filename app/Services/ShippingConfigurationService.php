<?php

namespace App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShippingConfigurationService
{
    public const STATES = ['AL','AK','AZ','AR','CA','CO','CT','DE','DC','FL','GA','HI','ID','IL','IN','IA','KS','KY','LA','ME','MD','MA','MI','MN','MS','MO','MT','NE','NV','NH','NJ','NM','NY','NC','ND','OH','OK','OR','PA','RI','SC','SD','TN','TX','UT','VT','VA','WA','WV','WI','WY'];

    public function saveZone(array $input, ?int $id = null): int
    {
        $data = Validator::make($input, [
            'name' => ['required','string','max:120',Rule::unique('shipping_zones','name')->ignore($id)],
            'is_active' => 'required|boolean',
            'states' => 'present|array|max:51',
            'states.*' => ['required','distinct',Rule::in(self::STATES)],
        ])->validate();
        try {
            return DB::transaction(function () use ($data, $id) {
                if ($id !== null) abort_unless(DB::table('shipping_zones')->where('id',$id)->lockForUpdate()->first(),404);
                $conflicts = DB::table('shipping_zone_states')->whereIn('state_code',$data['states']);
                if ($id !== null) $conflicts->where('shipping_zone_id','<>',$id);
                if ($conflicts->exists()) throw ValidationException::withMessages(['states'=>'States already assigned to another zone: '.$conflicts->pluck('state_code')->implode(', ').'.']);
                $zoneId = $this->persist('shipping_zones', ['name'=>$data['name'],'is_active'=>$data['is_active']], $id);
                DB::table('shipping_zone_states')->where('shipping_zone_id',$zoneId)->delete();
                if ($data['states'] !== []) DB::table('shipping_zone_states')->insert(array_map(fn ($state)=>['shipping_zone_id'=>$zoneId,'state_code'=>$state],$data['states']));
                return $zoneId;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['states'=>'A zone name or state was assigned by another request. Refresh and try again.']);
        }
    }

    public function deleteZone(int $id): void
    {
        DB::transaction(function () use ($id) {
            abort_unless(DB::table('shipping_zones')->where('id',$id)->lockForUpdate()->first(),404);
            DB::table('shipping_rates')->where('shipping_zone_id',$id)->delete();
            DB::table('shipping_zones')->where('id',$id)->delete();
        }, 3);
    }

    public function saveProfile(array $input, ?int $id = null): int
    {
        $data = Validator::make($input, [
            'name'=>['required','string','max:120',Rule::unique('shipping_profiles','name')->ignore($id)],
            'description'=>'nullable|string|max:2000', 'is_active'=>'required|boolean',
        ])->validate();
        try { return $this->persist('shipping_profiles',$data,$id); }
        catch (UniqueConstraintViolationException $e) { throw ValidationException::withMessages(['name'=>'That profile name is already in use.']); }
    }

    public function saveRate(array $input, ?int $id = null): int
    {
        $data = Validator::make($input, [
            'shipping_zone_id'=>'required|integer|exists:shipping_zones,id',
            'shipping_profile_id'=>'required|integer|exists:shipping_profiles,id',
            'method_code'=>['required','string','max:50','regex:/^[a-z][a-z0-9_-]*$/'],
            'name'=>'required|string|max:120','base_cents'=>'required|integer|min:0|max:100000000',
            'per_item_cents'=>'required|integer|min:0|max:100000000','free_threshold_cents'=>'nullable|integer|min:1|max:100000000',
            'min_business_days'=>'nullable|required_with:max_business_days|integer|min:0|max:365',
            'max_business_days'=>'nullable|required_with:min_business_days|integer|min:0|max:365|gte:min_business_days',
            'is_active'=>'required|boolean',
        ])->validate();
        $duplicate = DB::table('shipping_rates')->where('shipping_zone_id',$data['shipping_zone_id'])->where('shipping_profile_id',$data['shipping_profile_id'])->where('method_code',$data['method_code']);
        if ($id !== null) $duplicate->where('id','<>',$id);
        if ($duplicate->exists()) throw ValidationException::withMessages(['method_code'=>'This method already exists for the selected zone and profile.']);
        try { return $this->persist('shipping_rates',$data,$id); }
        catch (UniqueConstraintViolationException $e) { throw ValidationException::withMessages(['method_code'=>'This method already exists for the selected zone and profile.']); }
    }

    private function persist(string $table, array $data, ?int $id): int
    {
        $data['updated_at'] = now();
        if ($id === null) return DB::table($table)->insertGetId($data + ['created_at'=>now()]);
        abort_unless(DB::table($table)->where('id',$id)->exists(),404);
        DB::table($table)->where('id',$id)->update($data);
        return $id;
    }
}

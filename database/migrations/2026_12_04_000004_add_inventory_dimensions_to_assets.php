<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->json('inventory_group_ids')->nullable());
        // Only infer a dimension set when every active combination agrees.
        DB::table('assets')->whereExists(fn ($q) => $q->selectRaw('1')->from('product_variants')->whereColumn('product_variants.asset_id', 'assets.id'))->orderBy('id')->chunkById(100, function ($assets) {
            foreach ($assets as $asset) {
                $sets = []; $valid = true;
                $variants = DB::table('product_variants')->where('asset_id', $asset->id)->where('is_active', true)->get();
                foreach ($variants as $variant) {
                    $ids = json_decode($variant->option_value_ids, true) ?? [];
                    $groups = DB::table('asset_configuration_values as v')->join('asset_configuration_groups as g', 'g.id', '=', 'v.asset_configuration_group_id')->where('g.asset_id', $asset->id)->whereNull('g.deleted_at')->whereNull('v.deleted_at')->where('g.is_active', true)->where('v.is_active', true)->whereIn('v.id', $ids)->pluck('g.id')->map(fn ($id) => (int) $id)->all();
                    sort($groups, SORT_NUMERIC);
                    if (count($groups) !== count($ids) || count(array_unique($groups)) !== count($groups)) { $valid = false; break; }
                    $sets[] = json_encode($groups);
                }
                if ($valid && count(array_unique($sets)) === 1) DB::table('assets')->where('id', $asset->id)->update(['inventory_group_ids' => $sets[0]]);
            }
        });
    }
    public function down(): void { Schema::table('assets', fn (Blueprint $table) => $table->dropColumn('inventory_group_ids')); }
};

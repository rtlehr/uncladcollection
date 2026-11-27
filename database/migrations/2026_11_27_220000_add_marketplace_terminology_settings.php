<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    public function up(): void
    {
        foreach (config('marketplace-terminology') as $key => $definition) {
            DB::table('site_settings')->insertOrIgnore([
                'group_name' => 'terminology', 'setting_key' => $key,
                'setting_value' => $definition['default'], 'setting_type' => 'text',
                'description' => $definition['description'], 'is_public' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Cache::forget('site_settings');
        Cache::forget('public_site_settings');
    }

    public function down(): void
    {
        DB::table('site_settings')->where('group_name', 'terminology')
            ->whereIn('setting_key', array_keys(config('marketplace-terminology')))->delete();
        Cache::forget('site_settings');
        Cache::forget('public_site_settings');
    }
};

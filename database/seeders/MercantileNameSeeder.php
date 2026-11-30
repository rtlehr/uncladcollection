<?php

namespace Database\Seeders;

use App\Models\SiteSetting;
use App\Services\SiteSettingService;
use Illuminate\Database\Seeder;

class MercantileNameSeeder extends Seeder
{
    public function run(): void
    {
        SiteSetting::updateOrCreate(
            ['group_name' => 'general', 'setting_key' => 'site_name'],
            [
                'setting_value' => 'The Mercantile',
                'setting_type' => 'text',
                'description' => 'The public name of the website.',
                'is_public' => true,
            ],
        );

        app(SiteSettingService::class)->clearCache();
    }
}

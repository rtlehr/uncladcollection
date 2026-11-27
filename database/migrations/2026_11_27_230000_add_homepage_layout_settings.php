<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    private const SETTINGS = [
            'section_order' => ['["statistics","about","collections","discovery","articles","cta"]', 'json', 'Order of homepage body sections.'],
            'show_hero' => ['true', 'boolean', 'Show the homepage hero.'],
            'show_advertisement' => ['true', 'boolean', 'Show the homepage advertising placement.'],
            'show_about' => ['true', 'boolean', 'Show the About section.'],
            'show_discovery' => ['true', 'boolean', 'Show the configured discovery sections.'],
            'show_cta' => ['true', 'boolean', 'Show the closing account registration call to action.'],
            'about_eyebrow' => ['About us', 'text', 'Small heading above the About section.'],
            'about_card_1_title' => ['Respectful by design', 'text', 'About card 1 title.'],
            'about_card_1_description' => ['Carefully selected content for our audience.', 'textarea', 'About card 1 description.'],
            'about_card_2_title' => ['Purpose-built licensing', 'text', 'About card 2 title.'],
            'about_card_2_description' => ['Clear options for digital publishing, organizations, clubs, resorts, and campaigns.', 'textarea', 'About card 2 description.'],
            'about_card_3_title' => ['Community perspective', 'text', 'About card 3 title.'],
            'about_card_3_description' => ['Creative media and stories shaped around our community.', 'textarea', 'About card 3 description.'],
            'about_card_4_title' => ['More than stock media', 'text', 'About card 4 title.'],
            'about_card_4_description' => ['Stories, guidance, advocacy, ideas, and resources alongside the marketplace.', 'textarea', 'About card 4 description.'],
    ];

    public function up(): void
    {
        foreach (self::SETTINGS as $key => [$value, $type, $description]) {
            DB::table('site_settings')->insertOrIgnore([
                'group_name' => 'homepage', 'setting_key' => $key,
                'setting_value' => $value, 'setting_type' => $type,
                'description' => $description, 'is_public' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->clearCache();
    }

    public function down(): void
    {
        DB::table('site_settings')->where('group_name', 'homepage')->whereIn('setting_key', array_keys(self::SETTINGS))->delete();
        $this->clearCache();
    }

    private function clearCache(): void
    {
        Cache::forget('site_settings');
        Cache::forget('public_site_settings');
    }
};

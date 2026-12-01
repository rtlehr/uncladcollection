<?php

use App\Models\SiteSetting;
use App\Services\SiteSettingService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            ['show_logo', 'true', 'boolean', 'Display the email logo, falling back to the horizontal website logo.'],
            ['header_color', null, 'color', 'Header background. Leave unset to use the primary brand color.'],
            ['header_text_color', '#ffffff', 'color', 'Header text color.'],
            ['background_color', '#f5f5f5', 'color', 'Background outside the email content.'],
            ['footer_text', null, 'textarea', 'Optional plain-text footer. Leave blank to use the site name.'],
        ] as [$key, $value, $type, $description]) {
            SiteSetting::query()->firstOrCreate(
                ['group_name' => 'email', 'setting_key' => $key],
                ['setting_value' => $value, 'setting_type' => $type, 'description' => $description, 'is_public' => false],
            );
        }
        app(SiteSettingService::class)->clearCache();
    }

    public function down(): void
    {
        SiteSetting::query()->where('group_name', 'email')->whereIn('setting_key', ['show_logo', 'header_color', 'header_text_color', 'background_color', 'footer_text'])->delete();
        app(SiteSettingService::class)->clearCache();
    }
};

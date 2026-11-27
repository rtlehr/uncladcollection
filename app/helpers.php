<?php

use App\Services\SiteSettingService;

if (! function_exists('site_setting')) {
    function site_setting(string $key, mixed $default = null): mixed
    {
        return app(SiteSettingService::class)->get($key, $default);
    }
}

if (! function_exists('public_site_settings')) {
    function public_site_settings(): array
    {
        return app(SiteSettingService::class)->public();
    }
}

if (! function_exists('marketplace_site_name')) {
    function marketplace_site_name(): string
    {
        $fallback = trim((string) config('app.name', 'Marketplace Platform'));
        $fallback = $fallback !== '' ? $fallback : 'Marketplace Platform';
        if (! \Illuminate\Support\Facades\Schema::hasTable('site_settings')) {
            return $fallback;
        }
        $name = trim((string) site_setting('general.site_name', $fallback));

        return $name !== '' ? $name : $fallback;
    }
}

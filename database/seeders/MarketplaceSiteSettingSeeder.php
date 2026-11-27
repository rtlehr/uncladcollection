<?php

namespace Database\Seeders;

class MarketplaceSiteSettingSeeder extends SiteSettingSeeder
{
    protected function setting(string $group, string $key, ?string $value, string $type, string $description, bool $public = true): array
    {
        $name = (string) config('app.name');
        $overrides = [
            'general.site_name' => $name,
            'general.site_tagline' => null,
            'general.contact_email' => null,
            'branding.footer_text' => '© '.$name.'. All rights reserved.',
            'seo.default_meta_title' => $name,
            'seo.default_meta_description' => null,
            'homepage.hero_eyebrow' => 'Welcome',
            'homepage.hero_primary_button_label' => null,
            'homepage.hero_secondary_button_label' => null,
            'homepage.hero_title' => $name,
            'homepage.hero_description' => 'Explore our marketplace.',
            'homepage.statistics_heading' => 'Marketplace at a glance',
            'homepage.collections_title' => 'Explore our collections',
            'homepage.collections_description' => 'Browse our curated collections.',
            'homepage.images_title' => 'Explore our image library',
            'homepage.images_description' => 'Discover our imagery.',
            'homepage.articles_description' => 'Read our latest articles.',
            'homepage.why_title' => 'About our marketplace',
            'homepage.why_description' => 'Discover what we have to offer.',
            'homepage.cta_title' => 'Explore the marketplace',
            'homepage.cta_description' => 'Create an account to save favorites and explore our offerings.',
        ];
        $fullKey = $group.'.'.$key;
        if (array_key_exists($fullKey, $overrides)) {
            $value = $overrides[$fullKey];
        }

        return parent::setting($group, $key, $value, $type, str_replace('Unclad Collection', 'the marketplace', $description), $public);
    }
}

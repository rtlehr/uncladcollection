<?php

return [
    'categories' => [
        'Marketplace & Commerce' => ['store', 'asset_licensing', 'wish_lists', 'collections'],
        'Creative Tools' => ['creative_studio'],
        'Content & Publishing' => ['blog', 'forms'],
        'Marketing & Advertising' => ['advertising', 'marketing', 'marketplace_intelligence'],
        'AI Features' => ['ai_integration', 'ai_image_analysis', 'ai_content_studio', 'ai_search_analysis'],
        'Customer Services & Accounts' => ['support_tickets', 'page_help', 'customer_registration', 'customer_notifications'],
    ],
    'presets' => [
        'basic' => ['label' => 'Basic Business Website', 'description' => 'Core website and administration only.', 'features' => []],
        'blog' => ['label' => 'Blog / Content Website', 'description' => 'Publish articles with optional customer accounts.', 'features' => ['blog', 'customer_registration']],
        'catalog' => ['label' => 'Browse-only Catalog', 'description' => 'Display assets and collections without new purchases.', 'features' => ['store', 'collections']],
        'digital' => ['label' => 'Digital Marketplace', 'description' => 'Browse and purchase licensed digital assets.', 'features' => ['store', 'asset_licensing', 'wish_lists', 'collections', 'customer_registration', 'support_tickets', 'customer_notifications']],
        'creative' => ['label' => 'Creative Marketplace', 'description' => 'Digital marketplace with creative tools and a blog.', 'features' => ['store', 'asset_licensing', 'wish_lists', 'collections', 'creative_studio', 'blog', 'customer_registration', 'support_tickets', 'page_help', 'customer_notifications']],
        'full' => ['label' => 'Full Platform', 'description' => 'Enable every currently implemented optional feature.', 'features' => null],
    ],
];

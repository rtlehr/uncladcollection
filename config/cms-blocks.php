<?php

// Only registered, validated types may be stored.
$url = ['required', 'string', 'max:2048', 'regex:~\A(?:https://[^\s\\\\]+|/(?!/)[^\s\\\\]*)\z~i'];
$align = ['nullable', 'in:left,center,right'];
return [
    'heading' => ['label' => 'Heading', 'category' => 'basic', 'requires' => [], 'fields' => ['text' => ['required', 'string', 'max:500'], 'level' => ['required', 'integer', 'between:1,6'], 'align' => $align]],
    'text' => ['label' => 'Text', 'category' => 'basic', 'requires' => [], 'fields' => ['text' => ['required', 'string', 'max:20000'], 'align' => $align]],
    'spacer' => ['label' => 'Spacer', 'category' => 'basic', 'requires' => [], 'fields' => ['height' => ['required', 'integer', 'between:0,400']]],
    'divider' => ['label' => 'Divider', 'category' => 'basic', 'requires' => [], 'fields' => []],
    'rich_text' => ['label' => 'Rich Text', 'category' => 'basic', 'requires' => [], 'fields' => ['html' => ['present', 'nullable', 'string', 'max:20000']]],
    'image' => ['label' => 'Image', 'category' => 'basic', 'requires' => [], 'fields' => ['src' => ['present', 'nullable', ...array_slice($url, 1)], 'alt' => ['present', 'nullable', 'string', 'max:500'], 'caption' => ['present', 'nullable', 'string', 'max:500'], 'width' => ['required', 'integer', 'between:10,100'], 'align' => $align]],
    'button' => ['label' => 'Button', 'category' => 'basic', 'requires' => [], 'fields' => ['label' => ['required', 'string', 'max:120'], 'url' => $url, 'variant' => ['required', 'in:primary,outline'], 'align' => $align]],
    'video' => ['label' => 'Video', 'category' => 'advanced', 'requires' => [], 'fields' => ['src' => ['present', 'nullable', ...array_slice($url, 1)], 'caption' => ['present', 'nullable', 'string', 'max:500']]],
    'marketplace_search' => ['label' => 'Marketplace Search', 'category' => 'advanced', 'requires' => ['store'], 'fields' => ['placeholder' => ['nullable', 'string', 'max:120']]],
    'statistics' => ['label' => 'Website Statistics', 'category' => 'advanced', 'requires' => ['store','blog'], 'fields' => []],
    'advertisement' => ['label' => 'Advertising Placement', 'category' => 'advanced', 'requires' => ['advertising'], 'fields' => ['placement' => ['required', 'string', 'max:100', 'regex:/\A[a-zA-Z0-9_-]+\z/']]],
    'hero' => ['label' => 'Hero', 'category' => 'advanced', 'requires' => [], 'fields' => ['title' => ['required', 'string', 'max:500'], 'description' => ['present', 'nullable', 'string', 'max:2000'], 'src' => ['nullable', ...array_slice($url, 1)], 'height' => ['required', 'integer', 'between:120,800'], 'align' => $align, 'eyebrow' => ['nullable', 'string', 'max:500'], 'primary_label' => ['nullable', 'string', 'max:120'], 'primary_url' => ['nullable', ...array_slice($url, 1)], 'primary_feature' => ['nullable', 'in:store,blog'], 'secondary_label' => ['nullable', 'string', 'max:120'], 'secondary_url' => ['nullable', ...array_slice($url, 1)], 'secondary_feature' => ['nullable', 'in:store,blog'], 'show_search' => ['nullable', 'integer', 'in:0,1']]],
    'card' => ['label' => 'Content Card', 'category' => 'advanced', 'requires' => [], 'fields' => ['title' => ['required', 'string', 'max:500'], 'description' => ['present', 'nullable', 'string', 'max:2000'], 'src' => ['nullable', ...array_slice($url, 1)], 'align' => $align]],
    'call_to_action' => ['label' => 'Call to Action', 'category' => 'advanced', 'requires' => [], 'fields' => ['title' => ['required', 'string', 'max:500'], 'description' => ['present', 'nullable', 'string', 'max:2000'], 'label' => ['required', 'string', 'max:120'], 'url' => $url, 'align' => $align]],
    'featured_products' => ['label' => 'Featured Products', 'category' => 'dynamic', 'requires' => ['store'], 'fields' => ['limit' => ['required', 'integer', 'between:1,24']]],
    'featured_collections' => ['label' => 'Featured Collections', 'category' => 'dynamic', 'requires' => ['collections'], 'fields' => ['limit' => ['required', 'integer', 'between:1,24']]],
    'latest_articles' => ['label' => 'Latest Articles', 'category' => 'dynamic', 'requires' => ['blog'], 'fields' => ['limit' => ['required', 'integer', 'between:1,24']]],
];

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
    'hero' => ['label' => 'Hero', 'category' => 'advanced', 'requires' => [], 'fields' => ['title' => ['required', 'string', 'max:500'], 'description' => ['present', 'nullable', 'string', 'max:2000'], 'src' => ['nullable', ...array_slice($url, 1)], 'height' => ['required', 'integer', 'between:120,800'], 'align' => $align]],
    'card' => ['label' => 'Content Card', 'category' => 'advanced', 'requires' => [], 'fields' => ['title' => ['required', 'string', 'max:500'], 'description' => ['present', 'nullable', 'string', 'max:2000'], 'src' => ['nullable', ...array_slice($url, 1)], 'align' => $align]],
    'call_to_action' => ['label' => 'Call to Action', 'category' => 'advanced', 'requires' => [], 'fields' => ['title' => ['required', 'string', 'max:500'], 'description' => ['present', 'nullable', 'string', 'max:2000'], 'label' => ['required', 'string', 'max:120'], 'url' => $url, 'align' => $align]],
    'featured_products' => ['label' => 'Featured Products', 'category' => 'dynamic', 'requires' => ['store'], 'fields' => ['limit' => ['required', 'integer', 'between:1,24']]],
    'featured_collections' => ['label' => 'Featured Collections', 'category' => 'dynamic', 'requires' => ['collections'], 'fields' => ['limit' => ['required', 'integer', 'between:1,24']]],
    'latest_articles' => ['label' => 'Latest Articles', 'category' => 'dynamic', 'requires' => ['blog'], 'fields' => ['limit' => ['required', 'integer', 'between:1,24']]],
];

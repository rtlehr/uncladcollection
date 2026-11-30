<?php

// Only registered, validated types may be stored.
$url = ['required', 'string', 'max:2048', 'regex:~\A(?:https://[^\s\\\\]+|/(?!/)[^\s\\\\]*)\z~i'];
$align = ['nullable', 'in:left,center,right'];
$interactive = ['items' => ['required','string','max:120000'], 'initial' => ['required','in:first,none'], 'multiple' => ['required','integer','in:0,1'], 'icon' => ['required','in:chevron,plus'], 'label_color' => ['nullable','regex:/\A#[0-9a-fA-F]{6}\z/'], 'body_color' => ['nullable','regex:/\A#[0-9a-fA-F]{6}\z/'], 'label_background' => ['nullable','regex:/\A#[0-9a-fA-F]{6}\z/'], 'body_background' => ['nullable','regex:/\A#[0-9a-fA-F]{6}\z/'], 'label_size' => ['required','integer','between:10,40'], 'body_size' => ['required','integer','between:10,40'], 'gap' => ['required','integer','between:0,40']];
$gallery = ['items'=>['required','string','max:150000'], 'mode'=>['required','in:grid,masonry'], 'desktop_columns'=>['required','integer','between:1,6'], 'tablet_columns'=>['required','integer','between:1,4'], 'mobile_columns'=>['required','integer','between:1,2'], 'gap'=>['required','integer','between:0,40'], 'ratio'=>['required','in:square,landscape,portrait,natural'], 'lightbox'=>['required','integer','in:0,1'], 'captions'=>['required','integer','in:0,1'], 'thumbnails'=>['required','integer','in:0,1']];
return [
    'external_embed'=>['label'=>'External Content Embed','category'=>'presentation','requires'=>[],'fields'=>[
        'provider'=>['required','in:youtube,vimeo,calendar,spotify,soundcloud'],
        'url'=>['present','nullable','string','max:2048'], 'title'=>['nullable','string','max:200'],
        'ratio'=>['required','in:16:9,4:3,1:1,9:16,custom'], 'height'=>['required','integer','between:150,1000'],
        'click_to_load'=>['required','integer','in:0,1'], 'autoplay'=>['required','integer','in:0,1'],
    ]],
    'resources'=>['label'=>'Downloads & Resources','category'=>'presentation','requires'=>[],'fields'=>[
        'items'=>['required','string','max:10000'], 'layout'=>['required','in:cards,list,compact'],
        'button_label'=>['required','string','max:120'], 'desktop_columns'=>['required','integer','between:1,4'],
        'tablet_columns'=>['required','integer','between:1,3'], 'mobile_columns'=>['required','integer','between:1,2'],
    ]],
    'locations'=>['label'=>'Maps & Locations','category'=>'presentation','requires'=>[],'fields'=>[
        'items'=>['required','string','max:50000'], 'layout'=>['required','in:map,details,cards'],
        'provider'=>['required','in:osm,google'], 'height'=>['required','integer','between:200,700'], 'zoom'=>['required','integer','between:3,18'],
        'click_to_load'=>['required','integer','in:0,1'],
    ]],
    'events'=>['label'=>'Events','category'=>'presentation','requires'=>[],'fields'=>[
        'items'=>['required','string','max:160000'], 'filter'=>['required','in:all,upcoming'], 'sort'=>['required','in:manual,date'],
        'desktop_columns'=>['required','integer','between:1,4'], 'tablet_columns'=>['required','integer','between:1,3'], 'mobile_columns'=>['required','integer','between:1,2'], 'gap'=>['required','integer','between:0,40'],
        'card_background'=>['nullable','regex:/\A#[0-9a-fA-F]{6}\z/'],
    ]],
    'countdown'=>['label'=>'Countdown Timer','category'=>'presentation','requires'=>[],'fields'=>[
        'target'=>['present','nullable','date_format:Y-m-d\TH:i'], 'offset'=>['required','regex:/\A(?:[+-](?:0[0-9]|1[0-4]):(?:00|15|30|45))\z/'],
        'heading'=>['nullable','string','max:300'], 'expired_message'=>['nullable','string','max:500'],
        'expired_behavior'=>['required','in:message,zero,hide'], 'show_days'=>['required','integer','in:0,1'], 'show_hours'=>['required','integer','in:0,1'], 'show_minutes'=>['required','integer','in:0,1'], 'show_seconds'=>['required','integer','in:0,1'],
        'variant'=>['required','in:tiles,plain'], 'align'=>$align, 'gap'=>['required','integer','between:0,40'],
        'number_color'=>['nullable','regex:/\A#[0-9a-fA-F]{6}\z/'], 'tile_background'=>['nullable','regex:/\A#[0-9a-fA-F]{6}\z/'],
        'button_label'=>['nullable','string','max:120'], 'button_url'=>['nullable',...array_slice($url,1)], 'button_when'=>['required','in:always,before,after'],
    ]],
    'pricing_table'=>['label'=>'Pricing Table','category'=>'presentation','requires'=>[],'fields'=>[
        'items'=>['required','string','max:100000'], 'desktop_columns'=>['required','integer','between:1,4'],
        'tablet_columns'=>['required','integer','between:1,3'], 'mobile_columns'=>['required','integer','between:1,2'],
        'gap'=>['required','integer','between:0,40'], 'align'=>$align,
        'card_background'=>['nullable','regex:/\A#[0-9a-fA-F]{6}\z/'], 'accent_color'=>['nullable','regex:/\A#[0-9a-fA-F]{6}\z/'],
    ]],
    'testimonials'=>['label'=>'Testimonials','category'=>'presentation','requires'=>[],'fields'=>[
        'items'=>['required','string','max:100000'], 'desktop_columns'=>['required','integer','between:1,4'],
        'tablet_columns'=>['required','integer','between:1,3'], 'mobile_columns'=>['required','integer','between:1,2'],
        'gap'=>['required','integer','between:0,40'], 'align'=>$align, 'variant'=>['required','in:card,plain'],
        'show_rating'=>['required','integer','in:0,1'], 'show_avatar'=>['required','integer','in:0,1'],
        'card_background'=>['nullable','regex:/\A#[0-9a-fA-F]{6}\z/'], 'rating_color'=>['nullable','regex:/\A#[0-9a-fA-F]{6}\z/'],
    ]],
    'gallery'=>['label'=>'Image Gallery','category'=>'advanced','requires'=>[],'fields'=>$gallery],
    'carousel'=>['label'=>'Image Carousel','category'=>'advanced','requires'=>[],'fields'=>$gallery],
    'faq' => ['label'=>'FAQ', 'category'=>'advanced', 'requires'=>[], 'fields'=>$interactive],
    'accordion' => ['label'=>'Accordion', 'category'=>'advanced', 'requires'=>[], 'fields'=>$interactive],
    'tabs' => ['label'=>'Tabbed Content', 'category'=>'advanced', 'requires'=>[], 'fields'=>$interactive],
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
    'hero' => ['label' => 'Hero', 'category' => 'advanced', 'requires' => [], 'fields' => ['title' => ['required', 'string', 'max:500'], 'description' => ['present', 'nullable', 'string', 'max:2000'], 'description_html' => ['nullable', 'string', 'max:20000'], 'src' => ['nullable', ...array_slice($url, 1)], 'height' => ['required', 'integer', 'between:120,800'], 'align' => $align, 'eyebrow' => ['nullable', 'string', 'max:500'], 'primary_label' => ['nullable', 'string', 'max:120'], 'primary_url' => ['nullable', ...array_slice($url, 1)], 'primary_feature' => ['nullable', 'in:store,blog'], 'secondary_label' => ['nullable', 'string', 'max:120'], 'secondary_url' => ['nullable', ...array_slice($url, 1)], 'secondary_feature' => ['nullable', 'in:store,blog'], 'show_search' => ['nullable', 'integer', 'in:0,1']]],
    'card' => ['label' => 'Content Card', 'category' => 'advanced', 'requires' => [], 'fields' => ['title' => ['required', 'string', 'max:500'], 'description' => ['present', 'nullable', 'string', 'max:2000'], 'description_html' => ['nullable', 'string', 'max:20000'], 'src' => ['nullable', ...array_slice($url, 1)], 'align' => $align]],
    'call_to_action' => ['label' => 'Call to Action', 'category' => 'advanced', 'requires' => [], 'fields' => ['title' => ['required', 'string', 'max:500'], 'description' => ['present', 'nullable', 'string', 'max:2000'], 'description_html' => ['nullable', 'string', 'max:20000'], 'label' => ['required', 'string', 'max:120'], 'url' => $url, 'align' => $align]],
    'form' => ['label'=>'Form','category'=>'advanced','requires'=>['forms'],'fields'=>['form_id'=>['nullable','uuid'],'input_color'=>['nullable','regex:/^#[0-9a-fA-F]{6}$/'],'label_color'=>['nullable','regex:/^#[0-9a-fA-F]{6}$/'],'button_color'=>['nullable','regex:/^#[0-9a-fA-F]{6}$/'],'button_text'=>['nullable','regex:/^#[0-9a-fA-F]{6}$/'],'gap'=>['nullable','integer','between:0,40'],'radius'=>['nullable','integer','between:0,24']]],
    'brand_logo' => ['label' => 'Brand Logo', 'category' => 'website', 'requires' => [], 'fields' => ['variant' => ['required','in:auto,light,dark,full,icon'], 'width' => ['required','integer','between:40,600'], 'align' => $align, 'link_home' => ['required','integer','in:0,1']]],
    'social_media' => ['label' => 'Social Media', 'category' => 'website', 'requires' => [], 'fields' => ['size' => ['required','integer','between:16,64'], 'gap' => ['required','integer','between:0,40'], 'orientation' => ['required','in:horizontal,vertical'], 'show_labels' => ['required','integer','in:0,1'], 'align' => $align]],
    'copyright' => ['label' => 'Copyright', 'category' => 'website', 'requires' => [], 'fields' => ['text' => ['required','string','max:500'], 'align' => $align]],
    'contact_information' => ['label' => 'Contact Information', 'category' => 'website', 'requires' => [], 'fields' => ['email' => ['nullable','email','max:254'], 'show_email' => ['required','integer','in:0,1'], 'phone' => ['nullable','string','max:100'], 'address' => ['nullable','string','max:1000']]],
    'business_hours' => ['label' => 'Business Hours', 'category' => 'website', 'requires' => [], 'fields' => ['hours' => ['nullable','string','max:2000']]],
    'navigation_links' => ['label' => 'Navigation Links', 'category' => 'website', 'requires' => [], 'fields' => ['source' => ['required','in:header,footer_company,footer_resources,marketplace,custom'], 'links' => ['nullable','string','max:8000'], 'orientation' => ['required','in:horizontal,vertical'], 'align' => $align, 'gap' => ['required','integer','between:0,40']]],
    'legal_links' => ['label' => 'Legal Links', 'category' => 'website', 'requires' => [], 'fields' => ['orientation' => ['required','in:horizontal,vertical'], 'align' => $align, 'gap' => ['required','integer','between:0,40']]],
    'featured_products' => ['label' => 'Featured Products', 'category' => 'dynamic', 'requires' => ['store'], 'fields' => ['limit' => ['required', 'integer', 'between:1,24']]],
    'featured_collections' => ['label' => 'Featured Collections', 'category' => 'dynamic', 'requires' => ['collections'], 'fields' => ['limit' => ['required', 'integer', 'between:1,24']]],
    'latest_articles' => ['label' => 'Latest Articles', 'category' => 'dynamic', 'requires' => ['blog'], 'fields' => ['limit' => ['required', 'integer', 'between:1,24']]],
];

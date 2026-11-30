<?php

namespace App\Services\Ai;

class AiFeatureCatalog
{
    public const FEATURES = [
        'blog_analysis' => 'Blog analysis, SEO, and tags',
        'blog_image_prompt' => 'Blog detailed image prompts',
        'field_assistance' => 'Reusable field assistance',
        'customer_field_assistance' => 'Customer-facing field assistance',
        'image_field_prompt' => 'Reusable image prompt assistance',
        'image_field_vision' => 'Reusable image analysis (vision)',
        'image_prompt' => 'Standalone image prompt generator',
    ];

    public static function label(string $feature): string
    {
        return self::FEATURES[$feature] ?? $feature;
    }
}

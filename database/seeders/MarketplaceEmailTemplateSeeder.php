<?php

namespace Database\Seeders;

class MarketplaceEmailTemplateSeeder extends EmailTemplateSeeder
{
    protected function definitions(): array
    {
        $definitions = parent::definitions();
        $name = (string) config('app.name');
        foreach ($definitions as &$definition) {
            foreach (['subject', 'preview_text', 'body_text', 'description'] as $key) {
                if (isset($definition[$key])) {
                    $definition[$key] = str_replace('Unclad Collection', $name, $definition[$key]);
                }
            }
            if (isset($definition['body_html'])) {
                $definition['body_html'] = str_replace('Unclad Collection', e($name), $definition['body_html']);
            }
        }
        unset($definition);
        return $definitions;
    }
}

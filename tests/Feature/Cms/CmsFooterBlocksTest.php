<?php

use App\Services\Cms\BlockRegistry;
use App\Services\Cms\FooterStarterTemplates;
use App\Services\Cms\LayoutValidator;
use Illuminate\Validation\ValidationException;

it('registers all seven reusable website blocks', function () {
    $catalog = app(BlockRegistry::class)->catalog();
    foreach (['brand_logo','social_media','copyright','contact_information','business_hours','navigation_links','legal_links'] as $type) {
        expect($catalog[$type]['available'])->toBeTrue()->and($catalog[$type]['category'])->toBe('website');
    }
});

it('generates five valid independent footer templates with no database changes', function () {
    $templates = app(FooterStarterTemplates::class)->all();
    expect($templates)->toHaveCount(5);
    foreach ($templates as $template) {
        expect(app(LayoutValidator::class)->validate($template['layout']))->toBeArray();
        foreach ($template['layout']['sections'] as $section) {
            expect(array_sum(array_column($section['columns'],'width')))->toBe(100);
            expect($section)->not->toHaveKey('shared_section_id');
        }
    }
    $this->assertDatabaseCount('cms_templates',0);
});

it('validates manually entered navigation URLs and rejects unsafe destinations', function () {
    $layout = app(FooterStarterTemplates::class)->all()[0]['layout'];
    $block = &$layout['sections'][0]['columns'][1]['blocks'][1];
    $block['settings']['source']='custom';
    $block['settings']['links']="Home | /\nExternal | https://example.com";
    expect(app(LayoutValidator::class)->validate($layout))->toBeArray();
    foreach (['javascript:alert(1)', '//example.com', '/\\example.com', 'http://example.com'] as $bad) {
        $block['settings']['links']='Unsafe | '.$bad;
        expect(fn () => app(LayoutValidator::class)->validate($layout))->toThrow(ValidationException::class);
    }
});

it('rejects invalid block configuration', function () {
    $layout = app(FooterStarterTemplates::class)->all()[0]['layout'];
    $layout['sections'][0]['columns'][0]['blocks'][0]['settings']['width']=1000;
    expect(fn () => app(LayoutValidator::class)->validate($layout))->toThrow(ValidationException::class);
});

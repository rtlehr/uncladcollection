<?php

use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function cmsStyledLayout(): array
{
    return ['schema_version' => 1, 'sections' => [[
        'id' => (string) Str::uuid(),
        'style' => ['backgroundColor' => '#123456', 'paddingTop' => 24, 'backgroundImage' => '/storage/cms-media/example.png', 'gap' => 12],
        'columns' => [[
            'id' => (string) Str::uuid(), 'width' => 100,
            'style' => ['marginLeft' => 8, 'borderRadius' => 12],
            'blocks' => [[
                'id' => (string) Str::uuid(), 'type' => 'heading', 'settings' => ['text' => 'Example', 'level' => 2],
                'style' => ['color' => '#ffffff', 'fontSize' => 32, 'fontWeight' => 600, 'shadow' => 'small'],
            ]],
        ]],
    ]]];
}

it('preserves validated design settings at all three levels', function () {
    $layout = cmsStyledLayout();
    expect(app(LayoutValidator::class)->validate($layout))->toBe($layout);
});

it('accepts older layouts and reset styles', function () {
    $layout = cmsStyledLayout();
    unset($layout['sections'][0]['style'], $layout['sections'][0]['columns'][0]['style']);
    $layout['sections'][0]['columns'][0]['blocks'][0]['style'] = [];
    expect(app(LayoutValidator::class)->validate($layout))->toBe($layout);
});

it('rejects unsafe or unsupported design properties at every level', function () {
    $validator = app(LayoutValidator::class);
    foreach ([['backgroundImage' => 'javascript:alert(1)'], ['backgroundImage' => '//example.com/image.png'], ['backgroundImage' => '/bad"image.png'], ['backgroundColor' => 'red;display:none'], ['paddingTop' => -1], ['position' => 'fixed'], ['fontSize' => 999]] as $style) {
        foreach (['section', 'column', 'block'] as $scope) {
            $layout = cmsStyledLayout();
            if ($scope === 'section') $layout['sections'][0]['style'] = $style;
            if ($scope === 'column') $layout['sections'][0]['columns'][0]['style'] = $style;
            if ($scope === 'block') $layout['sections'][0]['columns'][0]['blocks'][0]['style'] = $style;
            expect(fn () => $validator->validate($layout))->toThrow(ValidationException::class);
        }
    }
});

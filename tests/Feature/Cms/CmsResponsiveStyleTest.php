<?php

use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function cmsResponsiveLayout(): array
{
    return ['schema_version' => 1, 'sections' => [[
        'id' => (string) Str::uuid(),
        'style' => ['backgroundColor' => '#123456', 'paddingTop' => 24],
        'columns' => [[
            'id' => (string) Str::uuid(), 'width' => 50,
            'blocks' => [[
                'id' => (string) Str::uuid(), 'type' => 'heading',
                'settings' => ['text' => 'Example', 'level' => 2],
            ]],
        ], ['id' => (string) Str::uuid(), 'width' => 50, 'blocks' => []]],
    ]]];
}

it('preserves independent device overrides at section column and block levels', function () {
    $layout = cmsResponsiveLayout();
    $layout['sections'][0]['responsive'] = [
        'desktop' => ['hidden' => false],
        'tablet' => ['columns' => 'row', 'widths' => [40, 60], 'style' => ['paddingTop' => 12]],
        'mobile' => ['columns' => 'stack', 'style' => ['backgroundColor' => '#ffffff', 'gap' => 0]],
    ];
    $layout['sections'][0]['columns'][0]['responsive'] = ['mobile' => ['hidden' => true]];
    $layout['sections'][0]['columns'][0]['blocks'][0]['responsive'] = ['mobile' => ['style' => ['fontSize' => 18]]];
    expect(app(LayoutValidator::class)->validate($layout))->toBe($layout);
});

it('accepts legacy layouts and empty device overrides', function () {
    $layout = cmsResponsiveLayout();
    expect(app(LayoutValidator::class)->validate($layout))->toBe($layout);
    $layout['sections'][0]['responsive'] = ['tablet' => [], 'mobile' => ['style' => []]];
    expect(app(LayoutValidator::class)->validate($layout))->toBe($layout);
});

it('rejects unsupported devices unsafe styles and invalid visibility', function () {
    foreach ([
        ['watch' => ['hidden' => true]], ['mobile' => ['hidden' => 'false']],
        ['mobile' => ['style' => ['backgroundImage' => 'javascript:alert(1)']]],
        ['tablet' => ['style' => ['fontSize' => 999]]],
        ['desktop' => ['style' => ['paddingTop' => 2]]], ['mobile' => ['unknown' => true]],
    ] as $responsive) {
        $layout = cmsResponsiveLayout();
        $layout['sections'][0]['columns'][0]['blocks'][0]['responsive'] = $responsive;
        expect(fn () => app(LayoutValidator::class)->validate($layout))->toThrow(ValidationException::class);
    }
});

it('validates device column layouts and restricts them to sections', function () {
    foreach ([['columns' => 'invalid'], ['widths' => [50, 40]], ['widths' => [100]], ['widths' => [0, 100]]] as $override) {
        $layout = cmsResponsiveLayout();
        $layout['sections'][0]['responsive'] = ['tablet' => $override];
        expect(fn () => app(LayoutValidator::class)->validate($layout))->toThrow(ValidationException::class);
    }
    $layout = cmsResponsiveLayout();
    $layout['sections'][0]['columns'][0]['responsive'] = ['mobile' => ['columns' => 'stack']];
    expect(fn () => app(LayoutValidator::class)->validate($layout))->toThrow(ValidationException::class);
});

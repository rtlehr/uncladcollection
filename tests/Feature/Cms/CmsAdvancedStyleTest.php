<?php

use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function cmsAdvancedStyleLayout(): array
{
    return ['schema_version' => 1, 'sections' => [[
        'id' => (string) Str::uuid(),
        'style' => ['backgroundMode' => 'gradient', 'gradientStart' => '#123456', 'gradientEnd' => '#abcdef', 'gradientAngle' => 90, 'overlayColor' => '#000000', 'overlayOpacity' => 20, 'verticalAlign' => 'center'],
        'responsive' => ['mobile' => ['style' => ['backgroundMode' => 'none', 'overlayOpacity' => 0]]],
        'columns' => [[
            'id' => (string) Str::uuid(), 'width' => 100,
            'style' => ['backgroundMode' => 'image', 'backgroundImage' => '/storage/cms-media/example.png', 'horizontalAlign' => 'center'],
            'blocks' => [[
                'id' => (string) Str::uuid(), 'type' => 'heading', 'settings' => ['text' => 'Example', 'level' => 2],
                'style' => ['borderWidth' => 2, 'borderStyle' => 'dashed', 'verticalAlign' => 'end'],
            ]],
        ]],
    ]]];
}

it('preserves advanced backgrounds overlays and alignment at every design level', function () {
    $layout = cmsAdvancedStyleLayout();
    expect(app(LayoutValidator::class)->validate($layout))->toBe($layout);
});

it('preserves explicit background suppression independently of the desktop design', function () {
    $layout = cmsAdvancedStyleLayout();
    $layout['sections'][0]['style']['backgroundMode'] = 'image';
    $layout['sections'][0]['style']['backgroundImage'] = '/storage/cms-media/example.png';
    $layout['sections'][0]['responsive']['tablet'] = ['style' => ['backgroundMode' => 'gradient']];
    expect(app(LayoutValidator::class)->validate($layout))->toBe($layout);
});

it('rejects unsupported or unsafe advanced style values including device overrides', function () {
    foreach ([['backgroundMode' => 'url'], ['gradientStart' => 'red;display:none'], ['gradientAngle' => 361], ['overlayOpacity' => -1], ['overlayColor' => 'transparent'], ['verticalAlign' => 'fixed'], ['horizontalAlign' => 'invalid'], ['borderStyle' => 'url(x)']] as $style) {
        $layout = cmsAdvancedStyleLayout();
        $layout['sections'][0]['columns'][0]['blocks'][0]['responsive'] = ['mobile' => ['style' => $style]];
        expect(fn () => app(LayoutValidator::class)->validate($layout))->toThrow(ValidationException::class);
    }
});

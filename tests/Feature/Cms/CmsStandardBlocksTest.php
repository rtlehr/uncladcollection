<?php

use App\Services\Cms\BlockRegistry;
use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function cmsStandardLayout(string $type, array $settings): array
{
    return ['schema_version' => 1, 'sections' => [[
        'id' => (string) Str::uuid(), 'columns' => [[
            'id' => (string) Str::uuid(), 'width' => 100, 'blocks' => [[
                'id' => (string) Str::uuid(), 'type' => $type, 'settings' => $settings,
            ]],
        ]],
    ]]];
}

it('registers and validates standard content blocks independently of marketplace features', function () {
    $examples = [
        'image' => ['src' => '/storage/example.png', 'alt' => 'Example', 'caption' => '', 'width' => 75, 'align' => 'center'],
        'button' => ['label' => 'Read more', 'url' => '/about', 'variant' => 'outline', 'align' => 'right'],
        'video' => ['src' => 'https://example.com/video.mp4', 'caption' => 'Example'],
        'hero' => ['title' => 'Welcome', 'description' => '', 'src' => null, 'height' => 320, 'align' => 'center'],
        'card' => ['title' => 'About us', 'description' => 'Our story', 'src' => null, 'align' => 'left'],
        'call_to_action' => ['title' => 'Join us', 'description' => '', 'label' => 'Explore', 'url' => '/', 'align' => 'center'],
        'rich_text' => ['html' => '<p><strong>Hello</strong></p>'],
    ];
    foreach ($examples as $type => $settings) {
        expect(app(BlockRegistry::class)->available($type))->toBeTrue();
        $layout = cmsStandardLayout($type, $settings);
        expect(app(LayoutValidator::class)->validate($layout))->toBe($layout);
    }
});

it('rejects unsafe media and destination URLs and invalid display settings', function () {
    $validator = app(LayoutValidator::class);
    foreach (['javascript:alert(1)', 'data:text/html,test', '//example.com', '/\\example.com', 'http://example.com'] as $url) {
        $layout = cmsStandardLayout('button', ['label' => 'Click', 'url' => $url, 'variant' => 'primary']);
        expect(fn () => $validator->validate($layout))->toThrow(ValidationException::class);
        $image = cmsStandardLayout('image', ['src' => $url, 'alt' => '', 'caption' => '', 'width' => 100]);
        expect(fn () => $validator->validate($image))->toThrow(ValidationException::class);
    }
    $layout = cmsStandardLayout('hero', ['title' => 'Welcome', 'description' => '', 'height' => 900]);
    expect(fn () => $validator->validate($layout))->toThrow(ValidationException::class);
});

it('sanitizes rich text before saving while preserving supported formatting', function () {
    $layout = cmsStandardLayout('rich_text', ['html' => '<p onclick="alert(1)"><strong>Hello</strong><script>alert(1)</script><img src="https://example.com/a.png" onerror="alert(1)"><a href="javascript:alert(1)">Link</a><img src="/storage/example.png" alt="Example"><a href="/about">About</a><a href="http://example.com">Unsafe</a></p>']);
    $clean = app(LayoutValidator::class)->validate($layout)['sections'][0]['columns'][0]['blocks'][0]['settings']['html'];
    expect($clean)->toContain('<strong>Hello</strong>', 'https://example.com/a.png', '/storage/example.png', 'href="/about"')->not->toContain('<script', 'onclick', 'onerror', 'javascript:', 'http://example.com');
});

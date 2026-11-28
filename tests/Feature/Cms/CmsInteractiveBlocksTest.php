<?php

use App\Services\Cms\BlockRegistry;
use App\Services\Cms\LayoutValidator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function interactiveTestLayout(string $type = 'faq', ?string $items = null): array
{
    return ['schema_version'=>1,'sections'=>[['id'=>(string) Str::uuid(),'columns'=>[['id'=>(string) Str::uuid(),'width'=>100,'blocks'=>[['id'=>(string) Str::uuid(),'type'=>$type,'settings'=>['items'=>$items ?? json_encode([['label'=>'Question','html'=>'<p>Answer</p>']]),'initial'=>'first','multiple'=>0,'icon'=>'chevron','label_size'=>16,'body_size'=>14,'gap'=>8]]]]]]]];
}

it('registers and validates all three interactive blocks', function () {
    foreach (['faq','accordion','tabs'] as $type) {
        expect(app(BlockRegistry::class)->available($type))->toBeTrue();
        expect(app(LayoutValidator::class)->validate(interactiveTestLayout($type)))->toBeArray();
    }
});

it('rejects malformed, empty, oversized and unexpected item structures', function () {
    foreach (['not json','[]',json_encode(array_fill(0,21,['label'=>'Q','html'=>'A'])),json_encode([['label'=>'Q','html'=>'A','unknown'=>1]]),json_encode([['label'=>'','html'=>'A']])] as $items) {
        expect(fn()=>app(LayoutValidator::class)->validate(interactiveTestLayout('faq',$items)))->toThrow(ValidationException::class);
    }
});

it('sanitizes rich content and preserves allowed formatting', function () {
    $layout=app(LayoutValidator::class)->validate(interactiveTestLayout('tabs',json_encode([['label'=>'Tab','html'=>'<p><strong>Safe</strong><script>alert(1)</script><img src=x onerror=alert(1)><img src="/storage/example.png" alt="Example"><a href="/about">About</a><a href="http://example.com">Unsafe</a></p>']])));
    $items=json_decode($layout['sections'][0]['columns'][0]['blocks'][0]['settings']['items'],true);
    expect($items[0]['html'])->toContain('<strong>Safe</strong>', '/storage/example.png', 'href="/about"')->not->toContain('<script','onerror','http://example.com');
});

it('rejects invalid interactive appearance and behavior', function () {
    foreach (['label_color'=>'url(evil)','label_size'=>100,'multiple'=>2,'icon'=>'unknown','initial'=>'all'] as $key=>$value) {
        $layout=interactiveTestLayout();
        $layout['sections'][0]['columns'][0]['blocks'][0]['settings'][$key]=$value;
        expect(fn()=>app(LayoutValidator::class)->validate($layout))->toThrow(ValidationException::class);
    }
});

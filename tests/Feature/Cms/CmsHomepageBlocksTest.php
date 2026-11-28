<?php

use App\Services\Cms\HomepageImportService;
use App\Services\Cms\LayoutValidator;
use App\Services\Cms\BlockRegistry;
use App\Services\Cms\DynamicBlockContent;
use App\Services\MarketplaceFeatureService;
use App\Models\User;
use Illuminate\Validation\ValidationException;

it('imports statistics advertising and embedded hero actions without separate button blocks', function () {
    $layout=app(HomepageImportService::class)->layout(['homepage'=>['hero_title'=>'Example','show_statistics'=>true,'show_advertisement'=>true]]);
    $blocks=collect($layout['sections'])->flatMap(fn($s)=>collect($s['columns'])->flatMap(fn($c)=>$c['blocks']));
    $hero=$blocks->firstWhere('type','hero');
    expect($hero['settings']['primary_url'])->toBe('/images')->and($hero['settings']['show_search'])->toBe(1)
        ->and($blocks->pluck('type')->contains('statistics'))->toBeTrue()
        ->and($blocks->pluck('type')->contains('advertisement'))->toBeTrue()
        ->and($blocks->pluck('type')->contains('button'))->toBeFalse();
    expect($layout['sections'][0]['style']['sectionWidth'])->toBe('bleed');
    app(LayoutValidator::class)->validate($layout);
});

it('validates section width and empty behavior and rejects unsafe hero links', function () {
    $validator=app(LayoutValidator::class);
    $layout=app(HomepageImportService::class)->layout(['homepage'=>[]]);
    $layout['sections'][0]['responsive']['mobile']=['style'=>['sectionWidth'=>'full','contentMaxWidth'=>600,'emptyMode'=>'hide_dynamic']];
    $validator->validate($layout);
    $invalid=$layout;
    $invalid['sections'][0]['style']['sectionWidth']='invalid';
    expect(fn()=>$validator->validate($invalid))->toThrow(ValidationException::class);
    $layout['sections'][0]['columns'][0]['blocks'][0]['settings']['primary_url']='javascript:alert(1)';
    expect(fn()=>$validator->validate($layout))->toThrow(ValidationException::class);
});

it('disables homepage-specific dynamic blocks when their features are disabled', function () {
    $user=User::factory()->create();
    $features=app(MarketplaceFeatureService::class);
    $features->update('store',false,$user->id);
    $features->update('advertising',false,$user->id);
    $registry=app(BlockRegistry::class);
    expect($registry->available('marketplace_search'))->toBeFalse()
        ->and($registry->available('statistics'))->toBeFalse()
        ->and($registry->available('advertisement'))->toBeFalse()
        ->and(app(DynamicBlockContent::class)->statistics())->toBe([]);
});

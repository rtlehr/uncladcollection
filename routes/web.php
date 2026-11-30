<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\Communications\UnsubscribeController;
use App\Http\Controllers\MarketingCampaignTrackingController;
use App\Http\Controllers\PublicAdController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\SharedWishListController;
use App\Http\Controllers\Admin\UserImpersonationController;
use App\Http\Controllers\PublicPageContactController;
use Illuminate\Support\Facades\Route;

Route::get('/cms-documents/metadata', [\App\Http\Controllers\CmsDocumentController::class,'metadata'])->middleware('throttle:120,1');
Route::get('/cms-documents/{id}/download', [\App\Http\Controllers\CmsDocumentController::class,'download'])->whereUuid('id')->middleware('throttle:60,1');

Route::get('/cms-forms/catalog', [\App\Http\Controllers\CmsPublicFormController::class,'catalog'])->middleware(['auth','verified','throttle:60,1']);
Route::get('/cms-forms/{id}', [\App\Http\Controllers\CmsPublicFormController::class,'show'])->whereUuid('id')->middleware('throttle:60,1');
Route::post('/cms-forms/{id}/ai-assistance', \App\Http\Controllers\CustomerFieldAssistanceController::class)->whereUuid('id')->middleware('throttle:6,1');
Route::post('/cms-forms/{id}', [\App\Http\Controllers\CmsPublicFormController::class,'store'])->whereUuid('id')->middleware('throttle:6,1');

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/communications/unsubscribe/confirmed', [UnsubscribeController::class, 'confirmed'])->name('communications.unsubscribe.confirmed');
Route::get('/communications/unsubscribe/{user}/{category}', [UnsubscribeController::class, 'show'])->middleware('signed')->name('communications.unsubscribe.show');
Route::post('/communications/unsubscribe/{user}/{category}', [UnsubscribeController::class, 'store'])->middleware(['signed', 'throttle:10,1'])->name('communications.unsubscribe.store');

Route::post('/marketing-campaigns/{marketingCampaign}/impression', [MarketingCampaignTrackingController::class, 'impression'])->name('marketing-campaigns.impression');
Route::post('/marketing-campaigns/{marketingCampaign}/click', [MarketingCampaignTrackingController::class, 'click'])->name('marketing-campaigns.click');
Route::get('/ads/placements/{placement}', [PublicAdController::class, 'show'])->name('ads.placements.show');
Route::post('/ads/creatives/{creative}/impression', [PublicAdController::class, 'impression'])->name('ads.creatives.impression');
Route::post('/ads/creatives/{creative}/click', [PublicAdController::class, 'click'])->name('ads.creatives.click');

Route::middleware(['auth', 'verified', 'permission:view_admin'])->group(function () {
    Route::redirect('dashboard', '/admin')->name('dashboard');
});

require __DIR__.'/account.php';
require __DIR__.'/settings.php';
require __DIR__.'/support.php';
require __DIR__.'/admin.php';
require __DIR__.'/favorite.php';
require __DIR__.'/user-images.php';
require __DIR__.'/checkout.php';
require __DIR__.'/user-blog.php';
require __DIR__.'/showcase.php';
require __DIR__.'/public-demo.php';
require __DIR__.'/seo.php';

require __DIR__.'/advertiser.php';
require __DIR__.'/admin-support.php';

Route::post('/impersonation/stop', [UserImpersonationController::class, 'destroy'])
    ->middleware('auth')
    ->name('impersonation.stop');

Route::get('/shared/wish-lists/{token}', SharedWishListController::class)->name('shared-wish-lists.show');

Route::post('/{publicPage:slug}/contact', PublicPageContactController::class)->middleware('throttle:6,1')->name('public-pages.contact');

// Keep this catch-all public-page route last so application routes retain priority.
Route::get('/{slug}', [PublicPageController::class, 'show'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->name('public-pages.show');

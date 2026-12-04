<?php

use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\StripeWebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/checkout/{image}', [CheckoutController::class, 'start'])
        ->middleware(['throttle:10,1', 'block.impersonation'])
        ->name('checkout.start');

    Route::get('/checkout/success', [CheckoutController::class, 'success'])
        ->name('checkout.success');

    Route::get('/checkout/cancel', [CheckoutController::class, 'cancel'])
        ->name('checkout.cancel');

    Route::get('/cart', [CartController::class, 'index'])
        ->name('cart.index');

    Route::post('/cart/items', [CartController::class, 'store'])
        ->middleware(['throttle:30,1', 'block.impersonation'])
        ->name('cart.items.store');

    Route::patch('/cart/items/{cartItem}', [CartController::class, 'update'])
        ->middleware(['throttle:30,1', 'block.impersonation'])
        ->name('cart.items.update');

    Route::delete('/cart/items/{cartItem}', [CartController::class, 'destroy'])
        ->middleware('block.impersonation')
        ->name('cart.items.destroy');

    Route::delete('/cart', [CartController::class, 'clear'])
        ->middleware('block.impersonation')
        ->name('cart.clear');

    Route::post('/cart/shipping-quote', [CartController::class, 'shippingQuote'])->middleware('throttle:60,1')->name('cart.shipping-quote');
    Route::post('/cart/checkout', [CartController::class, 'checkout'])
        ->middleware(['throttle:10,1', 'block.impersonation'])
        ->name('cart.checkout');
});

Route::post('/stripe/webhook', StripeWebhookController::class)
    ->middleware('throttle:120,1')
    ->name('stripe.webhook');

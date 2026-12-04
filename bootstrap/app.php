<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            'stripe/webhook',
        ]);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(prepend: [\App\Http\Middleware\EnsureMarketplaceFeatureEnabled::class], append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'enabled' => \App\Http\Middleware\EnsureUserIsEnabled::class,
            'advertiser.portal' => \App\Http\Middleware\EnsureAdvertiserPortalAccess::class,
            'block.impersonation' => \App\Http\Middleware\BlockDuringImpersonation::class,
        ]);

        $middleware->appendToGroup('web', [
            \App\Http\Middleware\EnsureUserIsEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('cms-forms/*', 'cms-documents/metadata', 'admin/cms-documents/catalog')
                || $request->is('api/*')
                || $request->is('cart/shipping-quote')
                || ($request->is('admin/communications/email-templates/*') && $request->expectsJson() && ! $request->header('X-Inertia'))
                || $request->is('admin/ai-content/field-assistance', 'admin/ai-content/image-field-assistance', 'support/ai-assistance')
                || $request->is('admin/cms-media', 'admin/cms-media/*', 'admin/cms-style-presets', 'admin/cms-style-presets/*', 'admin/cms-templates', 'admin/cms-templates/*'),
        );
    })->create();
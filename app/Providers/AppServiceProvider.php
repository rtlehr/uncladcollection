<?php

namespace App\Providers;

use App\Contracts\AssetVirusScanner;
use App\Analytics\AnalyticsReportCache;
use App\Models\AnalyticsEvent;
use App\Models\CommunicationSetting;
use Illuminate\Support\Facades\Schema;
use App\Models\PageHelp;
use App\Models\PublicPage;
use App\Models\User;
use App\Models\Order;
use App\Observers\OrderObserver;
use App\Policies\PageHelpPolicy;
use App\Policies\PublicPagePolicy;
use App\Services\NullAssetVirusScanner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\RegisterResponse;
use App\Listeners\RecordSuccessfulLogin;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use App\Listeners\SendMembershipWelcomeNotification;
use App\Listeners\UpdateEmailDeliveryLog;
use Illuminate\Auth\Events\Verified;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(\App\Services\MarketplaceFeatureService::class);
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(RegisterResponseContract::class, RegisterResponse::class);

        $this->app->bind(AssetVirusScanner::class, function ($app): AssetVirusScanner {
            $scanner = config('asset-media.virus_scanner', NullAssetVirusScanner::class);

            return $app->make($scanner);
        });
    }

    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureSupportRateLimits();
        $this->configureCommunicationSettings();

        AnalyticsEvent::created(fn () => app(AnalyticsReportCache::class)->flush());
        AnalyticsEvent::deleted(fn () => app(AnalyticsReportCache::class)->flush());

        Gate::policy(PageHelp::class, PageHelpPolicy::class);
        Gate::policy(PublicPage::class, PublicPagePolicy::class);
        Order::observe(OrderObserver::class);
        Event::listen(Login::class, RecordSuccessfulLogin::class);
        Event::listen(Verified::class, SendMembershipWelcomeNotification::class);
        Event::listen(NotificationSent::class, UpdateEmailDeliveryLog::class);
        Event::listen(NotificationFailed::class, UpdateEmailDeliveryLog::class);

        Gate::before(function (User $user, string $ability) {
            return $user->hasPermission($ability) ? true : null;
        });
    }



    protected function configureCommunicationSettings(): void
    {
        if (! Schema::hasTable('communication_settings')) {
            return;
        }

        $settings = CommunicationSetting::query()->first();

        if (! $settings) {
            return;
        }

        if ($settings->sender_email) {
            config([
                'mail.from.address' => $settings->sender_email,
                'mail.from.name' => $settings->sender_name ?: config('mail.from.name'),
            ]);
        }

        if ($settings->reply_to_email) {
            config([
                'mail.reply_to.address' => $settings->reply_to_email,
                'mail.reply_to.name' => $settings->reply_to_name,
            ]);
        }
    }

    protected function configureSupportRateLimits(): void
    {
        RateLimiter::for('support-public', function (Request $request): Limit {
            return Limit::perMinute((int) config('support.rate_limits.public_submissions_per_minute', 6))
                ->by($request->ip());
        });

        RateLimiter::for('support-guest-reply', function (Request $request): Limit {
            return Limit::perMinute((int) config('support.rate_limits.guest_replies_per_minute', 12))
                ->by($request->ip());
        });

        RateLimiter::for('support-member-write', function (Request $request): Limit {
            return Limit::perMinute((int) config('support.rate_limits.member_writes_per_minute', 20))
                ->by((string) ($request->user()?->id ?? $request->ip()));
        });
    }

    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(app()->isProduction());

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}

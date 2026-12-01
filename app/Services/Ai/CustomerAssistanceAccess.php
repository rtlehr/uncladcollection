<?php
namespace App\Services\Ai;

use App\Models\AiFeatureAssignment;
use App\Services\MarketplaceFeatureService;
use App\Services\UserImpersonationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class CustomerAssistanceAccess
{
    public function available(Request $request): bool
    {
        $settings = app(AiAdministrationSettings::class)->all();
        if (!$settings['customers'] || $request->session()->has(UserImpersonationService::ORIGINAL_USER_ID)) return false;
        if ($request->user() ? !$request->user()->email_verified_at : !$settings['guests']) return false;
        $features = app(MarketplaceFeatureService::class);
        if (!$features->enabled('ai_integration') || !$features->enabled('ai_content_studio')) return false;
        return AiFeatureAssignment::query()->where('feature', FieldAssistanceService::CUSTOMER_FEATURE)
            ->whereHas('primaryProvider', fn ($q) => $q->where('is_enabled', true))->exists();
    }

    public function reserve(Request $request): void
    {
        $identity = hash('sha256', $request->user() ? 'user:'.$request->user()->id : 'ip:'.$request->ip());
        $settings = app(AiAdministrationSettings::class)->all();
        $limits = [
            ['customer-ai:hour:'.$identity, (int)$settings['hourly'], 3600],
            ['customer-ai:day:'.$identity, (int)$settings['daily'], 86400],
            ['customer-ai:installation', (int)$settings['installation_daily'], 86400],
        ];
        $reserved = Cache::lock('customer-ai:quota-lock', 10)->get(function () use ($limits) {
            foreach ($limits as [$key,$max,$seconds]) if ($max <= 0 || RateLimiter::tooManyAttempts($key,$max)) return false;
            foreach ($limits as [$key,$max,$seconds]) RateLimiter::hit($key,$seconds);
            return true;
        });
        abort_unless($reserved === true, 429, 'AI assistance request limit reached. Try again later.');
    }
}

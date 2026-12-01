<?php

namespace App\Http\Middleware;

use App\Models\CartItem;
use App\Models\PublicPage;
use Illuminate\Support\Facades\Schema;
use App\Services\PageHelp\PageHelpContext;
use App\Services\AdminToolRegistry;
use App\Services\UserImpersonationService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),

            'name' => config('app.name'),
            'platform_name' => config('app.platform_name'),
            'cms_embed_providers' => fn () => config('cms-embeds', []),

            'auth' => fn () => [
                'user' => $user
                    ? [
                        'id' => $user->id,
                        'name' => $user->name,
                        'username' => $user->username,
                        'email' => $user->email,
                        'roles' => $user->roles()
                            ->orderBy('label')
                            ->pluck('label')
                            ->all(),
                        'role_names' => $user->roleNames(),
                        'permissions' => $user->allPermissionNames(),
                        'avatar_url' => $user->avatar_url,
                        'has_advertiser_portal' => app(\App\Services\MarketplaceFeatureService::class)->enabled('advertising') && $user->advertiserMemberships()->where('is_active', true)->exists(),
                    ]
                    : null,
            ],

            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'info' => fn () => $request->session()->get('info'),
                'support_success' => fn () => $request->session()->get('support_success'),
                'generated_prompt' => fn () => $request->session()->get('generated_prompt'),
            ],

            'features' => fn () => app(\App\Services\MarketplaceFeatureService::class)->all(),

            'ai_assistance' => function () use ($user, $request) {
                $keys = ['field_assistance', 'image_field_prompt', 'image_field_vision'];
                $features = app(\App\Services\MarketplaceFeatureService::class);
                if (! $user || ! in_array('manage_ai_content', $user->allPermissionNames(), true)
                    || $request->session()->has(UserImpersonationService::ORIGINAL_USER_ID)
                    || ! $features->enabled('ai_integration') || ! $features->enabled('ai_content_studio')) {
                    return array_fill_keys($keys, false);
                }
                $assistant = app(\App\Services\Ai\FieldAssistanceService::class);
                return array_combine($keys, array_map(fn ($key) => $assistant->available($key), $keys));
            },

            'site' => fn () => $this->sitePayload(),

            'seo' => fn () => $this->seoPayload(),

            'sidebarOpen' => ! $request->hasCookie('sidebar_state')
                || $request->cookie('sidebar_state') === 'true',

            'cart' => fn () => app(\App\Services\MarketplaceFeatureService::class)->enabled('store') ? $this->cartPayload($user?->id) : ['count' => 0, 'items' => []],

            'wish_lists' => fn () => app(\App\Services\MarketplaceFeatureService::class)->enabled('wish_lists') ? $this->wishListPayload($user?->id) : [],

            'notifications_summary' => fn () => $user ? [
                'unread_count' => Schema::hasTable('notifications') ? $user->unreadNotifications()->count() : 0,
                'recent' => Schema::hasTable('notifications') ? $user->notifications()->latest()->limit(5)->get()->map(fn ($notification) => [
                    'id' => $notification->id,
                    'title' => $notification->data['title'] ?? 'Account update',
                    'message' => $notification->data['message'] ?? '',
                    'read_at' => $notification->read_at?->toIso8601String(),
                    'created_at' => $notification->created_at?->diffForHumans(),
                ])->all() : [],
            ] : ['unread_count' => 0, 'recent' => []],

            'page_help' => fn () => app(PageHelpContext::class)->forRequest($request),

            'cms_footer' => fn () => app(\App\Services\Cms\FooterSelection::class)->publicPayload(),
            'cms_navigation_appearance' => fn () => app(\App\Services\Cms\NavigationService::class)->publicAppearance(),
            'cms_navigation' => fn () => app(\App\Services\Cms\NavigationService::class)->publicMenu($user),

            'public_page_navigation' => fn () => $this->publicPageNavigation(),

            'admin_tools' => fn () => app(AdminToolRegistry::class)->forUser($user),

            'impersonation' => fn () => app(UserImpersonationService::class)->payload($request),
        ];
    }

    private function sitePayload(): array
    {
        $settings = public_site_settings();
        $logo = fn (...$keys) => collect($keys)->map(fn ($key) => data_get($settings, 'branding.'.$key))->first(fn ($value) => is_string($value) && trim($value) !== '');

        return [
            'name' => marketplace_site_name(),
            'terminology' => collect(config('marketplace-terminology'))->mapWithKeys(function ($definition, $key) use ($settings) {
                $value = data_get($settings, 'terminology.'.$key);
                return [$key => is_string($value) && trim($value) !== '' ? trim($value) : $definition['default']];
            })->all(),
            'tagline' => data_get(
                $settings,
                'general.site_tagline',
            ),
            'contact_email' => data_get(
                $settings,
                'general.contact_email',
            ),
            'theme' => data_get(
                $settings,
                'branding.active_theme',
                'professional',
            ),
            'logo_url' => $logo('logo_horizontal', 'logo_full', 'site_logo'),
            'logo_full_url' => $logo('logo_full', 'site_logo'),
            'logo_horizontal_url' => $logo('logo_horizontal', 'logo_full', 'site_logo'),
            'logo_icon_url' => $logo('logo_icon', 'app_icon', 'logo_full', 'site_logo'),
            'logo_light_url' => data_get($settings, 'branding.logo_light'),
            'logo_dark_url' => data_get($settings, 'branding.logo_dark'),
            'email_logo_url' => $logo('email_logo', 'logo_horizontal', 'logo_full', 'site_logo'),
            'app_icon_url' => data_get($settings, 'branding.app_icon'),
            'primary_color' => data_get(
                $settings,
                'branding.primary_color',
                '#1E2A38',
            ),
            'secondary_color' => data_get(
                $settings,
                'branding.secondary_color',
                '#50634D',
            ),
            'accent_color' => data_get(
                $settings,
                'branding.accent_color',
                '#D9824B',
            ),
            'footer_text' => data_get(
                $settings,
                'branding.footer_text',
                '© '.marketplace_site_name().'. All rights reserved.',
            ),
            'social' => [
                'facebook_url' => data_get(
                    $settings,
                    'social.facebook_url',
                ),
                'instagram_url' => data_get(
                    $settings,
                    'social.instagram_url',
                ),
                'youtube_url' => data_get(
                    $settings,
                    'social.youtube_url',
                ),
                'pinterest_url' => data_get(
                    $settings,
                    'social.pinterest_url',
                ),
                'x_account_url' => data_get(
                    $settings,
                    'social.x_account_url',
                ),
            ],
        ];
    }


    private function seoPayload(): array
    {
        $settings = public_site_settings();
        $logo = fn (...$keys) => collect($keys)->map(fn ($key) => data_get($settings, 'branding.'.$key))->first(fn ($value) => is_string($value) && trim($value) !== '');

        $xUrl = data_get($settings, 'social.x_account_url');
        $xUsername = null;

        if (is_string($xUrl) && $xUrl !== '') {
            $path = trim((string) parse_url($xUrl, PHP_URL_PATH), '/');

            if ($path !== '') {
                $xUsername = '@'.ltrim($path, '@');
            }
        }

        $siteName = marketplace_site_name();
        $firstText = static function (...$values): ?string {
            foreach ($values as $value) {
                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            }

            return null;
        };

        return [
            'site_url' => rtrim(config('app.url'), '/'),
            'site_name' => $siteName,
            'default_title' => $firstText(
                data_get($settings, 'seo.default_meta_title'),
                data_get($settings, 'seo.default_title'),
                $siteName,
            ),
            'default_description' => $firstText(
                data_get($settings, 'seo.default_meta_description'),
                data_get($settings, 'seo.default_description'),
                data_get($settings, 'general.site_tagline'),
                'Explore our website and discover what we offer.',
            ),
            'default_image_url' => $firstText(
                data_get($settings, 'seo.default_social_image'),
                data_get($settings, 'branding.social_image'),
                $logo('logo_full', 'site_logo'),
            ),
            'x_username' => $xUsername,
            'locale' => str_replace('-', '_', app()->getLocale()),
        ];
    }


    private function publicPageNavigation(): array
    {
        if (! Schema::hasTable('public_pages')) {
            return [];
        }

        $locations = array_keys(config('public-pages.navigation_locations', []));
        $result = array_fill_keys($locations, []);

        PublicPage::query()->published()->orderBy('sort_order')->orderBy('title')
            ->get(['title', 'slug', 'page_type', 'navigation_label', 'navigation_locations'])
            ->each(function (PublicPage $page) use (&$result): void {
                if ($page->page_type === PublicPage::TYPE_SUPPORT && ! app(\App\Services\MarketplaceFeatureService::class)->enabled('support_tickets')) {
                    return;
                }
                foreach ($page->navigation_locations ?? [] as $location) {
                    if (array_key_exists($location, $result)) {
                        $result[$location][] = ['label'=>$page->navigationLabel(), 'href'=>$page->publicUrl()];
                    }
                }
            });

        return $result;
    }


    private function wishListPayload(?int $userId): array
    {
        if (! $userId || ! Schema::hasTable('wish_lists')) {
            return [];
        }

        return \App\Models\WishList::query()
            ->where('user_id', $userId)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'is_default'])
            ->map(fn (\App\Models\WishList $list) => [
                'id' => $list->id,
                'name' => $list->name,
                'is_default' => $list->is_default,
            ])
            ->all();
    }

    private function cartPayload(?int $userId): array
    {
        if (! $userId) {
            return [
                'count' => 0,
                'items' => [],
            ];
        }

        $query = CartItem::query()
            ->where('user_id', $userId);

        $count = (clone $query)->count();

        $items = $query
            ->select([
                'id',
                'image_id',
                'license_type_id',
                'price_cents',
                'created_at',
            ])
            ->with([
                'image:id,title,slug,thumbnail_path,icon_path',
                'licenseType:id,name',
            ])
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (CartItem $cartItem) => [
                'id' => $cartItem->id,
                'price_cents' => $cartItem->price_cents,
                'image' => [
                    'title' => $cartItem->image?->title,
                    'slug' => $cartItem->image?->slug,
                    'thumbnail_url' => $cartItem->image?->thumbnail_url,
                    'icon_url' => $cartItem->image?->icon_url,
                ],
                'license_type' => [
                    'name' => $cartItem->licenseType?->name,
                ],
            ])
            ->values();

        return [
            'count' => $count,
            'items' => $items,
        ];
    }
}

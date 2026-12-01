<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\SiteSetting;
use App\Services\Cms\HomepageSelection;
use App\Services\BrandingAssetService;
use App\Services\SiteSettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SiteSettingController extends Controller
{
    private const BRANDING_UPLOADS = [
        'logo_full' => ['mimes:svg,png,webp', 4096],
        'logo_horizontal' => ['mimes:svg,png,webp', 4096],
        'logo_icon' => ['mimes:svg,png,webp', 4096],
        'logo_light' => ['mimes:svg,png,webp', 4096],
        'logo_dark' => ['mimes:svg,png,webp', 4096],
        'watermark_logo' => ['mimes:png,webp', 4096],
        'social_image' => ['mimes:jpg,jpeg,png,webp', 8192],
        'email_logo' => ['mimes:jpg,jpeg,png,webp', 4096],
        'app_icon' => ['mimes:jpg,jpeg,png,webp', 4096],
    ];

    public function index(bool $showNavigation = false): Response
    {
        $groupOrder = ['general','terminology','branding','community','commerce','seo','email','social','homepage'];
        $settings = SiteSetting::query()
            ->orderByRaw("FIELD(group_name, '".implode("','", $groupOrder)."')")
            ->orderBy('setting_key')->get()->groupBy('group_name');

        $homepage = app(HomepageSelection::class);
        $footer = app(\App\Services\Cms\FooterSelection::class);
        $canActivate = request()->user()->hasPermission('publish_public_pages') && request()->user()->hasPermission('manage_public_pages');
        return Inertia::render('Admin/SiteSettings/Index', [
            'showNavigation' => $showNavigation,
            'navigation' => app(CmsNavigationController::class)->editorData(request()),
            'footerSelection' => [
                'selectedId' => $footer->selectedId(),
                'activeId' => $footer->activePage()?->id,
                'canActivate' => $canActivate,
                'pages' => $canActivate ? $footer->eligible()->orderBy('title')->get(['id', 'title', 'slug']) : [],
            ],
            'homepageSelection' => [
                'selectedId' => $homepage->selectedId(),
                'activeId' => $homepage->activePage()?->id,
                'canActivate' => $canActivate,
                'pages' => $canActivate ? $homepage->eligible()->orderBy('title')->get(['id', 'title', 'slug']) : [],
            ],
            'settings' => $settings,
            'heroAssetOptions' => Asset::query()->published()->orderBy('title')->get(['id','title','asset_type'])
                ->map(fn (Asset $asset) => ['value'=>(string)$asset->id,'label'=>$asset->title.' · '.$asset->asset_type->value])->values(),
        ]);
    }

    public function activateHomepage(Request $request, HomepageSelection $homepage): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('publish_public_pages') && $request->user()->hasPermission('manage_public_pages'), 403);
        $data = $request->validate([
            'public_page_id' => ['present', 'nullable', 'integer', 'min:1'],
            'expected_page_id' => ['present', 'nullable', 'integer', 'min:1'],
        ]);
        $homepage->select(isset($data['public_page_id']) ? (int) $data['public_page_id'] : null, isset($data['expected_page_id']) ? (int) $data['expected_page_id'] : null);
        return redirect()->route('admin.site-settings.index')->with('success', 'Homepage selection updated.');
    }

    public function activateFooter(Request $request, \App\Services\Cms\FooterSelection $footer): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('publish_public_pages') && $request->user()->hasPermission('manage_public_pages'), 403);
        $data = $request->validate([
            'public_page_id' => ['present', 'nullable', 'integer', 'min:1'],
            'expected_page_id' => ['present', 'nullable', 'integer', 'min:1'],
        ]);
        $footer->select(isset($data['public_page_id']) ? (int) $data['public_page_id'] : null, isset($data['expected_page_id']) ? (int) $data['expected_page_id'] : null);
        return redirect()->route('admin.site-settings.index')->with('success', 'Footer selection updated.');
    }

    public function update(Request $request, BrandingAssetService $branding): RedirectResponse
    {
        $rules = [
            'settings' => ['required','array'],
            'settings.*.id' => ['required','exists:site_settings,id'],
            'settings.*.setting_value' => ['nullable'],
            'branding_remove' => ['sometimes','array'],
            'branding_remove.*' => ['boolean'],
        ];
        foreach (self::BRANDING_UPLOADS as $key => [$mimeRule, $max]) {
            $rules["branding_uploads.{$key}"] = ['nullable','file',$mimeRule,"max:{$max}"];
        }
        $validated = $request->validate($rules);

        DB::transaction(function () use ($request, $validated, $branding) {
            foreach ($validated['settings'] as $index => $settingData) {
                $setting = SiteSetting::findOrFail($settingData['id']);
                $value = $settingData['setting_value'] ?? null;
                if ($setting->group_name === 'homepage' && in_array($setting->setting_key, ['show_hero', 'show_advertisement', 'show_about', 'show_discovery', 'show_cta'], true)) {
                    if (! in_array($value, [true, false, 'true', 'false', '1', '0', 1, 0], true)) {
                        throw ValidationException::withMessages(["settings.{$index}.setting_value" => 'Choose enabled or disabled.']);
                    }
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
                }
                if ($setting->group_name === 'homepage' && $setting->setting_key === 'section_order') {
                    $allowed = ['statistics', 'about', 'collections', 'discovery', 'articles', 'cta'];
                    $order = is_string($value) ? json_decode($value, true) : null;
                    if (! is_array($order) || ! array_is_list($order) || count($order) !== count($allowed)
                        || count(array_filter($order, fn ($key) => is_string($key) && in_array($key, $allowed, true))) !== count($allowed)
                        || count(array_unique($order)) !== count($allowed)) {
                        throw ValidationException::withMessages(["settings.{$index}.setting_value" => 'Include each homepage section exactly once.']);
                    }
                    $value = json_encode($order);
                }
                if ($setting->group_name === 'terminology') {
                    if ($value !== null && (! is_string($value) || mb_strlen($value) > 80 || preg_match('/[\x00-\x1F\x7F]/', $value))) {
                        throw ValidationException::withMessages(["settings.{$index}.setting_value" => 'Use a single line of text, up to 80 characters.']);
                    }
                    $value = is_string($value) ? trim($value) : null;
                }
                if ($setting->group_name === 'branding' && in_array($setting->setting_key, ['primary_color', 'secondary_color', 'accent_color'], true)) {
                    if ($value !== null && $value !== '' && (! is_string($value) || ! preg_match('/^#[0-9a-fA-F]{6}$/D', $value))) {
                        throw ValidationException::withMessages(["settings.{$index}.setting_value" => 'Use a six-digit hexadecimal color, such as #123456.']);
                    }
                }
                if ($setting->group_name === 'email') {
                    $emailRules = match ($setting->setting_key) {
                        'show_logo' => ['required', 'in:true,false,1,0'],
                        'header_color', 'header_text_color', 'background_color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
                        'footer_text' => ['nullable', 'string', 'max:1000'],
                        default => [],
                    };
                    if ($emailRules) {
                        $validator = \Illuminate\Support\Facades\Validator::make(['value' => $value], ['value' => $emailRules]);
                        if ($validator->fails()) {
                            throw ValidationException::withMessages(["settings.{$index}.setting_value" => $validator->errors()->first('value')]);
                        }
                    }
                }
                $setting->update(['setting_value' => $value]);
            }

            foreach (self::BRANDING_UPLOADS as $key => $_rules) {
                $setting = SiteSetting::query()->where('group_name','branding')->where('setting_key',$key)->first();
                if (! $setting) continue;

                if ((bool) data_get($validated, "branding_remove.{$key}", false)) {
                    $branding->delete($setting->setting_value);
                    $setting->update(['setting_value'=>null]);
                }

                if ($file = $request->file("branding_uploads.{$key}")) {
                    try {
                        $url = $branding->store($file, $key);
                        $setting->update(['setting_value'=>$url]);
                        if ($key === 'app_icon') $branding->generateAppIcons($file);
                    } catch (\RuntimeException $exception) {
                        throw ValidationException::withMessages(["branding_uploads.{$key}"=>$exception->getMessage()]);
                    }
                }
            }
        });

        app(SiteSettingService::class)->clearCache();
        return redirect()->route('admin.site-settings.index')->with('success','Site settings updated.');
    }
}

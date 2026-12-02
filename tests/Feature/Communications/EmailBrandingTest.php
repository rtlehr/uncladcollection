<?php

use App\Models\SiteSetting;
use App\Services\Communications\EmailBranding;
use App\Services\Communications\RenderedEmailTemplate;
use App\Services\SiteSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function setEmailBrandingValue(string $group, string $key, ?string $value, string $type = 'text'): void
{
    SiteSetting::query()->updateOrCreate(['group_name' => $group, 'setting_key' => $key], ['setting_value' => $value, 'setting_type' => $type, 'is_public' => false]);
    app(SiteSettingService::class)->clearCache();
}

it('renders installation branding in shared email views', function () {
    config(['app.url' => 'https://shop.example.com']);
    setEmailBrandingValue('general', 'site_name', 'Example Shop');
    setEmailBrandingValue('branding', 'email_logo', '/storage/logo.png');
    setEmailBrandingValue('email', 'header_color', '#123456');
    setEmailBrandingValue('email', 'footer_text', 'Thanks <friends>');
    $template = new RenderedEmailTemplate('sample', 'Hello', 'Preview', '<p>Body</p>', 'Body');
    $html = view('emails.templated', ['template' => $template, 'unsubscribeUrl' => 'https://shop.example.com/unsubscribe'])->render();
    expect($html)->toContain('https://shop.example.com/storage/logo.png', '#123456', 'Example Shop', 'Thanks &lt;friends&gt;', 'https://shop.example.com/unsubscribe');
    expect(view('emails.templated-text', ['template' => $template])->render())->toContain('Thanks');
});

it('falls back to safe colors and the horizontal logo and allows hiding it', function () {
    setEmailBrandingValue('branding', 'email_logo', 'javascript:alert(1)');
    setEmailBrandingValue('branding', 'logo_horizontal', 'https://shop.example.com/logo.png');
    setEmailBrandingValue('branding', 'primary_color', '#112233');
    setEmailBrandingValue('email', 'header_color', 'invalid');
    expect(app(EmailBranding::class)->values())->toMatchArray(['header' => '#112233', 'logo' => 'https://shop.example.com/logo.png']);
    setEmailBrandingValue('email', 'show_logo', 'false', 'boolean');
    expect(app(EmailBranding::class)->values()['logo'])->toBeNull();
});

it('embeds an uploaded logo in the actual outgoing message without a public URL', function () {
    config(['app.url' => 'http://127.0.0.1:8000']);
    \Illuminate\Support\Facades\Storage::fake('public');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII=');
    \Illuminate\Support\Facades\Storage::disk('public')->put('site/branding/test.png', $png);
    setEmailBrandingValue('branding', 'email_logo', 'http://127.0.0.1:8000/storage/site/branding/test.png');
    $template = new RenderedEmailTemplate('sample', 'Hello', 'Preview', '<p>Body</p>', 'Body');
    $sent = \Illuminate\Support\Facades\Mail::mailer('array')->to('test@example.com')->send(new \App\Mail\RenderedTemplateMail($template));
    $email = $sent->getOriginalMessage();
    expect($email->getHtmlBody())->toContain('src="cid:')->not->toContain('127.0.0.1');
    expect($email->getAttachments())->toHaveCount(1);
    expect($email->getAttachments()[0]->getDisposition())->toBe('inline');
    expect($email->getAttachments()[0]->getBody())->toBe($png);
});

it('falls back to a stored horizontal logo then to text when no usable logo exists', function () {
    \Illuminate\Support\Facades\Storage::fake('public');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII=');
    \Illuminate\Support\Facades\Storage::disk('public')->put('site/branding/horizontal.png', $png);
    setEmailBrandingValue('branding', 'email_logo', '/storage/site/branding/missing.png');
    setEmailBrandingValue('branding', 'logo_horizontal', '/storage/site/branding/horizontal.png');
    expect(app(EmailBranding::class)->inlineLogo()['bytes'])->toBe($png);
    setEmailBrandingValue('branding', 'logo_horizontal', 'https://example.com/remote.png');
    $template = new RenderedEmailTemplate('sample', 'Hello', 'Preview', '<p>Body</p>', 'Body');
    $sent = \Illuminate\Support\Facades\Mail::mailer('array')->to('test@example.com')->send(new \App\Mail\RenderedTemplateMail($template));
    expect($sent->getOriginalMessage()->getHtmlBody())->not->toContain('<img');
    expect($sent->getOriginalMessage()->getAttachments())->toBeEmpty();
    setEmailBrandingValue('branding', 'logo_horizontal', '/storage/site/branding/horizontal.png');
    setEmailBrandingValue('email', 'show_logo', 'false', 'boolean');
    expect(app(EmailBranding::class)->inlineLogo())->toBeNull();
});

it('uses the current installation name and footer without retaining previous branding', function () {
    $renderer = app(\App\Services\Communications\EmailTemplateRenderer::class);
    setEmailBrandingValue('general', 'site_name', 'First Shop');
    setEmailBrandingValue('email', 'footer_text', 'First footer');
    $first = $renderer->render('account.welcome', ['site_name' => 'Wrong name', 'customer_name' => 'Member', 'account_url' => 'https://example.com/account']);
    expect($first->subject)->toBe('Welcome to First Shop');
    expect(view('emails.templated-text', ['template' => $first])->render())->toContain('First footer');
    setEmailBrandingValue('general', 'site_name', 'Second Shop');
    setEmailBrandingValue('email', 'footer_text', '');
    $second = $renderer->render('account.welcome', ['customer_name' => 'Member', 'account_url' => 'https://example.com/account']);
    expect($second->subject)->toBe('Welcome to Second Shop');
    expect(view('emails.templated-text', ['template' => $second])->render())->toContain('This message was sent by Second Shop.')->not->toContain('First Shop', 'First footer');
});

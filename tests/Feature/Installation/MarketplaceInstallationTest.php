<?php

use App\Models\EmailTemplate;
use App\Models\SiteSetting;
use App\Models\User;
use Database\Seeders\MarketplaceInstallationSeeder;
use Illuminate\Support\Facades\Hash;

it('seeds generic settings and permissions without creating demo users', function (): void {
    config(['app.name' => 'Example Marketplace']);
    $this->seed(MarketplaceInstallationSeeder::class);
    expect(User::count())->toBe(0)
        ->and(SiteSetting::where('group_name', 'general')->where('setting_key', 'site_name')->value('setting_value'))->toBe('Example Marketplace')
        ->and(EmailTemplate::where('subject', 'like', '%Unclad Collection%')->exists())->toBeFalse();
});

it('provisions an administrator and refuses a second installation', function (): void {
    config(['app.name' => 'Example Marketplace']);
    $this->artisan('marketplace:install')
        ->expectsConfirmation('Initialize this empty installation?', 'yes')
        ->expectsQuestion('Administrator name', 'Example Admin')
        ->expectsQuestion('Administrator username', 'example-admin')
        ->expectsQuestion('Administrator email', 'admin@example.test')
        ->expectsQuestion('Administrator password (at least 12 characters, mixed case, number and symbol)', 'Example!Pass1234')
        ->expectsQuestion('Confirm password', 'Example!Pass1234')
        ->assertSuccessful();
    $admin = User::where('email', 'admin@example.test')->firstOrFail();
    expect(User::count())->toBe(1)
        ->and($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->hasPermission('view_admin'))->toBeTrue()
        ->and(Hash::check('Example!Pass1234', $admin->password))->toBeTrue();
    $this->artisan('marketplace:install')->assertFailed();
});

it('refuses demo user and advertising seeders outside development', function (): void {
    app()->instance('env', 'staging');
    foreach ([\Database\Seeders\DevelopmentUserSeeder::class, \Database\Seeders\AdvertisingPipelineDemoSeeder::class] as $seeder) {
        expect(fn () => $this->seed($seeder))->toThrow(\RuntimeException::class);
    }
    expect(User::count())->toBe(0);
});


it('uses the configured site name in newly seeded email templates', function (): void {
    config(['app.name' => 'Example Marketplace']);
    $this->seed(MarketplaceInstallationSeeder::class);
    $renderer = app(\App\Services\Communications\EmailTemplateRenderer::class);
    $data = ['customer_name' => 'Example', 'account_url' => 'https://example.test/account'];
    expect($renderer->render('account.welcome', $data)->subject)->toBe('Welcome to Example Marketplace');
    SiteSetting::where('group_name', 'general')->where('setting_key', 'site_name')->update(['setting_value' => 'Another Website']);
    app(\App\Services\SiteSettingService::class)->clearCache();
    expect($renderer->render('account.welcome', $data)->subject)->toBe('Welcome to Another Website');
});

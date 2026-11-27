<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\User;
use Database\Seeders\MarketplaceInstallationSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class InstallMarketplace extends Command
{
    protected $signature = 'marketplace:install';

    protected $description = 'Initialize a fresh marketplace with core settings and an administrator (no demo data)';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('This command requires an interactive terminal.');
            return self::FAILURE;
        }

        if (! Schema::hasTable('users') || ! Schema::hasTable('site_settings')) {
            $this->error('Run the database migrations first.');
            return self::FAILURE;
        }

        if (User::query()->exists() || SiteSetting::query()->where('group_name', 'general')->where('setting_key', 'site_name')->exists()) {
            $this->error('Installation refused: users or an initialized site name already exist.');
            return self::FAILURE;
        }

        $this->info('Site: '.config('app.name').' | URL: '.config('app.url').' | Database: '.DB::connection()->getDatabaseName());
        if (! $this->confirm('Initialize this empty installation?')) {
            return self::FAILURE;
        }

        $name = $this->ask('Administrator name');
        $username = $this->ask('Administrator username', 'admin');
        $email = $this->ask('Administrator email');
        $password = $this->secret('Administrator password (at least 12 characters, mixed case, number and symbol)');
        $confirmation = $this->secret('Confirm password');
        $validator = Validator::make([
            'name' => $name, 'username' => $username, 'email' => $email,
            'password' => $password, 'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $username, $email, $password): void {
            if (User::query()->exists() || SiteSetting::query()->where('group_name', 'general')->where('setting_key', 'site_name')->exists()) {
                throw new \RuntimeException('Installation is no longer empty.');
            }
            $this->laravel->make(MarketplaceInstallationSeeder::class)->setContainer($this->laravel)->setCommand($this)->__invoke();
            $admin = User::query()->create([
                'name' => $name, 'username' => $username, 'email' => $email,
                'password' => $password,
            ]);
            // The operator provisions the initial administrator locally, without sending email.
            $admin->forceFill(['email_verified_at' => now()])->save();
            $admin->roles()->attach(Role::query()->where('name', 'admin')->firstOrFail()->id);
        });

        $this->info('Marketplace initialized. Configure branding, content and integrations before opening the site.');
        return self::SUCCESS;
    }
}

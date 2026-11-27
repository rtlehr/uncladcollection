<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class MarketplaceInstallationSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            MarketplaceSiteSettingSeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
            MarketplaceEmailTemplateSeeder::class,
            SupportTicketCategorySeeder::class,
            AdPlacementSeeder::class,
        ]);
    }
}

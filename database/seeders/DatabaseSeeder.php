<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Base data needed by every installation. Demo products are NOT included;
     * run DemoCatalogueSeeder explicitly if you want sample items.
     * Create the first administrator with: php artisan lincare:create-admin
     */
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            StarterCatalogueSeeder::class,
            DeliveryAreaSeeder::class,
        ]);
    }
}

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Chaque seeder peut être relancé sans créer de doublon ni écraser une modification. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CatalogSeeder::class,
            ParkingSeeder::class,
            StaffSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}

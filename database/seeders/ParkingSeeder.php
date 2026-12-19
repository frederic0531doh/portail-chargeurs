<?php

namespace Database\Seeders;

use App\Enums\ParkingSite;
use App\Models\Parking;
use Illuminate\Database\Seeder;

/** Parcs des zones portuaires. Adresse, position, capacité et horaires restent null : [à fournir] par l'OIC. */
class ParkingSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            [ParkingSite::AbidjanPort, 'Parc de stationnement — zone portuaire d’Abidjan'],
            [ParkingSite::SanPedroPort, 'Parc de stationnement — zone portuaire de San Pedro'],
        ] as [$site, $name]) {
            Parking::query()->withTrashed()->firstOrCreate(['site' => $site], ['name' => $name]);
        }
    }
}

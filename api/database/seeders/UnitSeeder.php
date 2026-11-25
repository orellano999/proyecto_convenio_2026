<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            [
                'name'      => 'Rectorado UNLPam',
                'code'      => 'RECT',
                'type'      => 'rectorado',
                'address'   => 'Cnel. Gil 353, Santa Rosa, La Pampa',
                'phone'     => '+54 2954 451600',
                'email'     => 'rectorado@unlpam.edu.ar',
                'latitude'  => -36.6183000,
                'longitude' => -64.2901000,
                'active'    => true,
            ],
            [
                'name'      => 'Facultad de Ingeniería',
                'code'      => 'FING',
                'type'      => 'facultad',
                'address'   => 'Calle 110 esq. 9, General Pico, La Pampa',
                'phone'     => '+54 2302 422780',
                'email'     => 'decano@ing.unlpam.edu.ar',
                'latitude'  => -35.6565000,
                'longitude' => -63.7588000,
                'active'    => true,
            ],
            [
                'name'      => 'Facultad de Ciencias Exactas y Naturales',
                'code'      => 'EXACTAS',
                'type'      => 'facultad',
                'address'   => 'Av. Uruguay 151, Santa Rosa, La Pampa',
                'phone'     => '+54 2954 425166',
                'email'     => 'exactas@exactas.unlpam.edu.ar',
                'latitude'  => -36.6212000,
                'longitude' => -64.2860000,
                'active'    => true,
            ],
            [
                'name'      => 'Facultad de Ciencias Económicas y Jurídicas',
                'code'      => 'FCEJ',
                'type'      => 'facultad',
                'address'   => 'Cnel. Gil 353 1er Piso, Santa Rosa, La Pampa',
                'phone'     => '+54 2954 451620',
                'email'     => 'economicas@eco.unlpam.edu.ar',
                'latitude'  => -36.6183000,
                'longitude' => -64.2901000,
                'active'    => true,
            ],
            [
                'name'      => 'Facultad de Ciencias Humanas',
                'code'      => 'HUMANAS',
                'type'      => 'facultad',
                'address'   => 'Cnel. Gil 353 2do Piso, Santa Rosa, La Pampa',
                'phone'     => '+54 2954 451630',
                'email'     => 'humanas@humanas.unlpam.edu.ar',
                'latitude'  => -36.6183000,
                'longitude' => -64.2901000,
                'active'    => true,
            ],
            [
                'name'      => 'Facultad de Agronomía',
                'code'      => 'AGRO',
                'type'      => 'facultad',
                'address'   => 'Ruta Nacional 35 Km 334, Santa Rosa, La Pampa',
                'phone'     => '+54 2954 459200',
                'email'     => 'agronomia@agro.unlpam.edu.ar',
                'latitude'  => -36.5780000,
                'longitude' => -64.2750000,
                'active'    => true,
            ],
            [
                'name'      => 'Facultad de Ciencias Veterinarias',
                'code'      => 'VET',
                'type'      => 'facultad',
                'address'   => 'Calle 5 esq. 116, General Pico, La Pampa',
                'phone'     => '+54 2302 421607',
                'email'     => 'veterinarias@vet.unlpam.edu.ar',
                'latitude'  => -35.6601000,
                'longitude' => -63.7620000,
                'active'    => true,
            ],
        ];

        foreach ($units as $unit) {
            Unit::updateOrCreate(['code' => $unit['code']], $unit);
        }
    }
}

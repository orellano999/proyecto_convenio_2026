<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $fing = Unit::where('code', 'FING')->first();
        $rectorado = Unit::where('code', 'RECT')->first();

        $users = [
            [
                'name'     => 'Administrador del Sistema',
                'email'    => 'admin@unlpam.edu.ar',
                'password' => Hash::make('Password123!'),
                'role'     => Role::Admin,
                'unit_id'  => null, // Alcance global
                'active'   => true,
            ],
            [
                'name'     => 'Gestor de Convenios Ingeniería',
                'email'    => 'gestor.fing@unlpam.edu.ar',
                'password' => Hash::make('Password123!'),
                'role'     => Role::Gestor,
                'unit_id'  => $fing?->id,
                'active'   => true,
            ],
            [
                'name'     => 'Revisor Jurídico Rectorado',
                'email'    => 'revisor@unlpam.edu.ar',
                'password' => Hash::make('Password123!'),
                'role'     => Role::Revisor,
                'unit_id'  => $rectorado?->id,
                'active'   => true,
            ],
            [
                'name'     => 'Usuario de Consulta Ingeniería',
                'email'    => 'consulta.fing@unlpam.edu.ar',
                'password' => Hash::make('Password123!'),
                'role'     => Role::Consulta,
                'unit_id'  => $fing?->id,
                'active'   => true,
            ],
        ];

        foreach ($users as $user) {
            User::updateOrCreate(['email' => $user['email']], $user);
        }
    }
}

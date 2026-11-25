<?php

namespace Database\Seeders;

use App\Models\AgreementType;
use Illuminate\Database\Seeder;

class AgreementTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            [
                'name'        => 'Convenio Marco de Colaboración',
                'code'        => 'marco_colaboracion',
                'category'    => 'colaboracion',
                'description' => 'Instrumento general que sienta las bases de cooperación institucional.',
            ],
            [
                'name'        => 'Convenio Específico de Colaboración',
                'code'        => 'especifico_colaboracion',
                'category'    => 'colaboracion',
                'description' => 'Instrumento derivado de un marco que detalla actividades, recursos y plazos.',
            ],
            [
                'name'        => 'Convenio Marco de Pasantía',
                'code'        => 'marco_pasantia',
                'category'    => 'pasantia',
                'description' => 'Acuerdo marco entre la Universidad y una entidad para habilitar pasantías estudiantiles.',
            ],
            [
                'name'        => 'Convenio Específico de Pasantía',
                'code'        => 'especifico_pasantia',
                'category'    => 'pasantia',
                'description' => 'Acuerdo individual de pasantía que vincula al pasante con plan de trabajo, tutores y carga horaria.',
            ],
            [
                'name'        => 'Adenda',
                'code'        => 'adenda',
                'category'    => 'adenda',
                'description' => 'Instrumento que modifica, prorroga o complementa un convenio existente.',
            ],
        ];

        foreach ($types as $type) {
            AgreementType::updateOrCreate(['code' => $type['code']], $type);
        }
    }
}

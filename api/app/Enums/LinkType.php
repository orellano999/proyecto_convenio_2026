<?php

namespace App\Enums;

enum LinkType: string
{
    case EspecificoDe = 'especifico_de';
    case AdendaDe = 'adenda_de';
    case RenovacionDe = 'renovacion_de';
    case SustituyeA = 'sustituye_a';
    case RelacionadoCon = 'relacionado_con';

    public function label(): string
    {
        return match ($this) {
            self::EspecificoDe => 'Específico de',
            self::AdendaDe => 'Adenda de',
            self::RenovacionDe => 'Renovación de',
            self::SustituyeA => 'Sustituye a',
            self::RelacionadoCon => 'Relacionado con',
        };
    }
}

<?php

namespace App\Enums;

enum DocumentType: string
{
    case Principal = 'principal';
    case Anexo = 'anexo';
    case Dictamen = 'dictamen';
    case Resolucion = 'resolucion';
    case Otro = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::Principal  => 'Documento Principal',
            self::Anexo      => 'Anexo',
            self::Dictamen   => 'Dictamen',
            self::Resolucion => 'Resolución',
            self::Otro       => 'Otro',
        };
    }
}

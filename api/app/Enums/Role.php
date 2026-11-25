<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Gestor = 'gestor';
    case Revisor = 'revisor';
    case Consulta = 'consulta';

    /**
     * Retorna los roles que pueden crear/editar convenios.
     */
    public static function canManage(): array
    {
        return [self::Admin, self::Gestor];
    }

    /**
     * Retorna los roles que pueden aprobar/devolver.
     */
    public static function canReview(): array
    {
        return [self::Admin, self::Revisor];
    }
}

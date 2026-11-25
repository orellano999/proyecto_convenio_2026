<?php

namespace App\Enums;

enum AgreementStatus: string
{
    case Draft = 'draft';
    case Review = 'review';
    case Approved = 'approved';
    case Signed = 'signed';
    case Completed = 'completed';
    case Abandoned = 'abandoned';
    case Rescinded = 'rescinded';
    case Archived = 'archived';

    /**
     * Transiciones válidas desde cada estado.
     * Análogo a una State Machine de .NET.
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Review],
            self::Review => [self::Approved, self::Draft],
            self::Approved => [self::Signed, self::Review],
            self::Signed => [self::Completed, self::Abandoned, self::Rescinded, self::Archived],
            self::Completed, self::Abandoned => [self::Archived],
            self::Rescinded => [self::Archived],
            self::Archived => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions());
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Review => 'En Revisión',
            self::Approved => 'Aprobado',
            self::Signed => 'Firmado',
            self::Completed => 'Finalizado',
            self::Abandoned => 'Abandonado',
            self::Rescinded => 'Rescindido',
            self::Archived => 'Archivado',
        };
    }
}

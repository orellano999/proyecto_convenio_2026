<?php

namespace App\Policies;

use App\Enums\AgreementStatus;
use App\Models\Agreement;
use App\Models\User;

class AgreementPolicy
{
    /**
     * El Administrador posee superpoderes globales.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return null;
    }

    /**
     * Determina si el usuario puede listar convenios.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    /**
     * Determina si el usuario puede ver la ficha de un convenio específico.
     */
    public function view(User $user, Agreement $agreement): bool
    {
        if ($user->hasGlobalAccess()) {
            return true;
        }

        return $user->unit_id !== null && $user->unit_id === $agreement->unit_id;
    }

    /**
     * Determina si el usuario puede crear convenios.
     */
    public function create(User $user): bool
    {
        return $user->isGestor();
    }

    /**
     * Determina si el usuario puede modificar un convenio.
     */
    public function update(User $user, Agreement $agreement): bool
    {
        if ($user->isGestor()) {
            // Un gestor solo edita convenios de su unidad en borrador o devueltos
            return $user->unit_id === $agreement->unit_id &&
                   in_array($agreement->status, [AgreementStatus::Draft, AgreementStatus::Review]);
        }

        return false;
    }

    /**
     * Determina si el usuario puede revisar, aprobar o devolver con observaciones.
     */
    public function review(User $user, Agreement $agreement): bool
    {
        if ($user->isRevisor()) {
            if ($user->hasGlobalAccess() || $user->unit_id === $agreement->unit_id) {
                return $agreement->status === AgreementStatus::Review;
            }
        }

        return false;
    }

    /**
     * Solo Admin puede eliminar lógicamente un convenio.
     */
    public function delete(User $user, Agreement $agreement): bool
    {
        return false; // El admin es cubierto por before()
    }
}

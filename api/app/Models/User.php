<?php

namespace App\Models;

use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'unit_id',
        'active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'active' => 'boolean',
        ];
    }

    // ─── Helpers de Rol ─────────────────────────────

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isGestor(): bool
    {
        return $this->role === Role::Gestor;
    }

    public function isRevisor(): bool
    {
        return $this->role === Role::Revisor;
    }

    public function isConsulta(): bool
    {
        return $this->role === Role::Consulta;
    }

    /**
     * Determina si el usuario tiene alcance global (admin o sin unidad específica).
     */
    public function hasGlobalAccess(): bool
    {
        return $this->isAdmin() || ($this->isRevisor() && $this->unit_id === null);
    }

    // ─── Relaciones ─────────────────────────────────

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(Agreement::class, 'created_by');
    }

    public function statusTransitions(): HasMany
    {
        return $this->hasMany(StatusTransition::class);
    }

    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }
}

<?php

namespace App\Models;

use App\Enums\AgreementStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Agreement extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'title',
        'type_id',
        'unit_id',
        'object',
        'scope',
        'obligations',
        'rescission_conditions',
        'legal_framework',
        'resolution',
        'file_reference',
        'renewal_conditions',
        'confidentiality',
        'notes',
        'signed_at',
        'started_at',
        'expires_at',
        'notice_at',
        'ended_at',
        'status',
        'version',
        'created_by',
    ];

    protected $casts = [
        'status' => AgreementStatus::class,
        'signed_at' => 'date',
        'started_at' => 'date',
        'expires_at' => 'date',
        'notice_at' => 'date',
        'ended_at' => 'date',
        'version' => 'integer',
    ];

    // ─── Scopes de Consulta ─────────────────────────

    /**
     * Filtra los convenios según el alcance del usuario (alcance global o por su unidad).
     */
    public function scopeForUser(Builder $query, User $user): Builder
    {
        if ($user->hasGlobalAccess()) {
            return $query;
        }

        return $query->where('unit_id', $user->unit_id);
    }

    public function scopeStatus(Builder $query, AgreementStatus|string $status): Builder
    {
        return $query->where('status', $status instanceof AgreementStatus ? $status->value : $status);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if ($term === null || $term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('title', 'like', "%{$term}%")
                ->orWhere('code', 'like', "%{$term}%")
                ->orWhere('object', 'like', "%{$term}%")
                ->orWhere('resolution', 'like', "%{$term}%")
                ->orWhere('file_reference', 'like', "%{$term}%");
        });
    }

    // ─── Reglas de Negocio ──────────────────────────

    /**
     * Valida si cumple con el requisito de al menos dos partes registradas,
     * incluyendo la UNLPam, antes de ser aprobado.
     */
    public function hasRequiredParties(): bool
    {
        $parties = $this->parties;
        if ($parties->count() < 2) {
            return false;
        }

        return $parties->contains('is_unlpam', true);
    }

    /**
     * Verifica si el convenio está próximo a vencer (dentro de N días).
     */
    public function isExpiringSoon(int $days = 30): bool
    {
        if (! $this->expires_at) {
            return false;
        }

        return $this->expires_at->isFuture() && now()->diffInDays($this->expires_at) <= $days;
    }

    // ─── Relaciones ─────────────────────────────────

    public function type(): BelongsTo
    {
        return $this->belongsTo(AgreementType::class, 'type_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function parties(): HasMany
    {
        return $this->hasMany(Party::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function people(): HasMany
    {
        return $this->hasMany(AgreementPerson::class);
    }

    public function transitions(): HasMany
    {
        return $this->hasMany(StatusTransition::class)->orderBy('created_at', 'desc')->orderByDesc('id');
    }

    public function observations(): HasMany
    {
        return $this->hasMany(Observation::class)->orderBy('created_at', 'desc');
    }

    public function links(): HasMany
    {
        return $this->hasMany(AgreementLink::class, 'agreement_id');
    }

    public function linkedBy(): HasMany
    {
        return $this->hasMany(AgreementLink::class, 'linked_agreement_id');
    }
}

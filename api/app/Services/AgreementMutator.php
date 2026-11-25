<?php

namespace App\Services;

use App\Enums\AgreementStatus;
use App\Enums\LinkType;
use App\Models\Agreement;
use App\Models\AgreementLink;
use App\Models\AgreementPerson;
use App\Models\AuditLog;
use App\Models\MutationConflict;
use App\Models\Observation;
use App\Models\Party;
use App\Models\Person;
use App\Models\Representative;
use App\Models\StatusTransition;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AgreementMutator
{
    public function __construct(private DocumentWorkflow $documents) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function execute(User $actor, int $agreementId, int $expectedVersion, string $operationId, string $action, array $payload): array
    {
        $hashPayload = $payload;
        if ($action === 'document_submit') {
            unset($hashPayload['stored_path']);
        }
        $hash = hash('sha256', json_encode($this->canonicalize([
            'agreement_id' => $agreementId, 'version' => $expectedVersion,
            'action' => $action, 'payload' => $hashPayload,
        ]), JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $agreementId, $expectedVersion, $operationId, $action, $payload, $hash): array {
            $actor = User::findOrFail($actor->id);
            abort_unless($actor->active, 401, 'La cuenta está desactivada.');
            $agreement = Agreement::query()->forUser($actor)->findOrFail($agreementId);
            Gate::forUser($actor)->authorize('view', $agreement);

            if (in_array($action, ['document_review', 'resolve_conflict'], true)) {
                abort_unless($actor->isAdmin(), 403);
            }

            $receipt = DB::table('mutation_receipts')->where('user_id', $actor->id)
                ->where('operation_id', $operationId)->first();

            if ($receipt) {
                if (! hash_equals($receipt->request_hash, $hash)) {
                    throw new HttpException(409, 'La operation_id ya fue utilizada para otra solicitud.');
                }

                return json_decode($receipt->result, true, flags: JSON_THROW_ON_ERROR);
            }

            $conflict = MutationConflict::where('user_id', $actor->id)->where('operation_id', $operationId)->first();
            if ($conflict !== null) {
                abort_unless(hash_equals($conflict->request_hash, $hash), 409, 'La operation_id ya fue utilizada para otra solicitud.');

                return $this->conflictResult($agreement, $conflict);
            }

            if (in_array($action, ['update', 'participation', 'link', 'party', 'representative'], true)) {
                Gate::forUser($actor)->authorize('update', $agreement);
                $this->require($agreement->status === AgreementStatus::Draft, 'status', 'Devolvé el convenio a borrador antes de editarlo.');
            }
            if ($action === 'observation') {
                Gate::forUser($actor)->authorize('review', $agreement);
                $this->require(in_array($agreement->status, [AgreementStatus::Draft, AgreementStatus::Review], true), 'status', 'Las observaciones corresponden a borradores o convenios en revisión.');
            }
            if ($action === 'observation_resolve') {
                abort_unless(Gate::forUser($actor)->allows('review', $agreement) || Gate::forUser($actor)->allows('update', $agreement), 403);
            }
            if ($expectedVersion < $agreement->version && in_array($action, ['update', 'participation', 'link', 'document_submit', 'observation'], true)) {
                $conflict = MutationConflict::create([
                    'agreement_id' => $agreementId, 'user_id' => $actor->id, 'operation_id' => $operationId,
                    'request_hash' => $hash, 'base_version' => $expectedVersion, 'action' => $action,
                    'payload' => $payload, 'server_snapshot' => $agreement->attributesToArray(), 'status' => 'pending',
                ]);
                AuditLog::create([
                    'user_id' => $actor->id, 'action' => 'conflict_submitted', 'model_type' => MutationConflict::class,
                    'model_id' => $conflict->id, 'new_values' => ['agreement_id' => $agreementId, 'action' => $action],
                ]);

                return $this->conflictResult($agreement, $conflict);
            }
            if ($agreement->version !== $expectedVersion) {
                throw new HttpException(409, 'El convenio cambió. Actualizá la ficha antes de continuar.');
            }

            $before = $agreement->attributesToArray();
            if ($action === 'status') {
                $resourceId = $this->transition($actor, $agreement, $payload);
            } elseif ($action === 'document_submit') {
                $resourceId = $this->documents->submit($actor, $agreement, $payload);
            } elseif ($action === 'document_review') {
                $resourceId = $this->documents->review($actor, $agreement, $payload);
            } elseif ($action === 'resolve_conflict') {
                $resourceId = $this->resolveConflict($actor, $agreement, $payload);
            } elseif ($action === 'observation') {
                $resourceId = $this->observation($actor, $agreement, $payload);
            } elseif ($action === 'observation_resolve') {
                $observation = $agreement->observations()->findOrFail($payload['observation_id']);
                $this->require($observation->isPending(), 'observation_id', 'La observación ya fue resuelta.');
                $this->require(trim($payload['resolution_response']) !== '', 'resolution_response', 'La respuesta es obligatoria.');
                $observation->update(['status' => 'resolved', 'resolved_by' => $actor->id, 'resolved_at' => now(), 'resolution_response' => trim($payload['resolution_response'])]);
                $resourceId = $observation->id;
            } else {
                Gate::forUser($actor)->authorize('update', $agreement);
                $this->require($agreement->status === AgreementStatus::Draft, 'status', 'Devolvé el convenio a borrador antes de editarlo.');
                $resourceId = match ($action) {
                    'update' => $this->update($agreement, $payload),
                    'participation' => $this->participation($agreement, $payload),
                    'link' => $this->link($actor, $agreement, $payload),
                    'party' => $this->party($agreement, $payload),
                    'representative' => $this->representative($agreement, $payload),
                    default => throw new \InvalidArgumentException('Acción de convenio desconocida.'),
                };
            }

            $affected = Agreement::query()->whereKey($agreementId)->where('version', $expectedVersion)
                ->update(['version' => $expectedVersion + 1]);
            if ($affected !== 1) {
                throw new HttpException(409, 'El convenio cambió durante la operación.');
            }

            $agreement->refresh();
            AuditLog::create([
                'user_id' => $actor->id, 'action' => $action,
                'model_type' => Agreement::class, 'model_id' => $agreementId,
                'old_values' => $before,
                'new_values' => ['agreement' => $agreement->attributesToArray(), 'payload' => $payload, 'resource_id' => $resourceId],
            ]);
            $result = [
                'agreement_id' => $agreementId, 'version' => $agreement->version,
                'resource_id' => $resourceId, 'status' => $agreement->status->value,
            ];
            DB::table('mutation_receipts')->insert([
                'user_id' => $actor->id, 'operation_id' => $operationId,
                'agreement_id' => $agreementId, 'request_hash' => $hash,
                'result' => json_encode($result, JSON_THROW_ON_ERROR), 'created_at' => now(),
            ]);

            return $result;
        }, attempts: 3);
    }

    /** @return array<string, mixed> */
    private function conflictResult(Agreement $agreement, MutationConflict $conflict): array
    {
        return [
            'http_status' => 409, 'message' => 'La propuesta se conservó para resolución administrativa.',
            'agreement_id' => $agreement->id, 'version' => $agreement->version,
            'conflict_id' => $conflict->id, 'conflict_status' => $conflict->status,
        ];
    }

    /** @param array<string, mixed> $payload */
    private function resolveConflict(User $actor, Agreement $agreement, array $payload): int
    {
        $conflict = MutationConflict::where('agreement_id', $agreement->id)->findOrFail($payload['conflict_id']);
        $this->require($conflict->status === 'pending', 'conflict_id', 'El conflicto ya está resuelto.');
        $this->require(trim($payload['reason']) !== '', 'reason', 'El fundamento es obligatorio.');
        if ($payload['decision'] === 'apply_proposal') {
            if ($conflict->action === 'document_submit') {
                $author = User::findOrFail($conflict->user_id);
                $this->documents->submit($author, $agreement, $conflict->payload);
            } elseif ($conflict->action === 'observation') {
                $this->require(in_array($agreement->status, [AgreementStatus::Draft, AgreementStatus::Review], true), 'status', 'La revisión del convenio ya terminó.');
                $this->observation(User::findOrFail($conflict->user_id), $agreement, $conflict->payload);
            } else {
                $this->require($agreement->status === AgreementStatus::Draft, 'status', 'Solo se aplican ediciones a borradores.');
                match ($conflict->action) {
                    'update' => $this->update($agreement, $conflict->payload),
                    'participation' => $this->participation($agreement, $conflict->payload),
                    'link' => $this->link($actor, $agreement, $conflict->payload),
                    default => throw new \InvalidArgumentException('Propuesta no soportada.'),
                };
            }
        }
        $conflict->update([
            'status' => $payload['decision'] === 'apply_proposal' ? 'applied' : 'kept_current',
            'resolved_by' => $actor->id, 'resolved_at' => now(), 'reason' => trim($payload['reason']),
        ]);

        return $conflict->id;
    }

    /** @param array<string, mixed> $payload */
    private function update(Agreement $agreement, array $payload): int
    {
        $agreement->fill($payload)->save();

        return $agreement->id;
    }

    /** @param array<string, mixed> $payload */
    private function participation(Agreement $agreement, array $payload): int
    {
        if (isset($payload['person'])) {
            $payload['person_id'] = Person::create($payload['person'])->id;
            unset($payload['person']);
        }

        return AgreementPerson::create(['agreement_id' => $agreement->id, ...$payload])->id;
    }

    /** @param array<string, mixed> $payload */
    private function party(Agreement $agreement, array $payload): int
    {
        $name = trim($payload['institution_name']);
        $this->require($name !== '', 'institution_name', 'La institución es obligatoria.');
        $existing = $agreement->parties()->get();
        $this->require(! $existing->contains(fn (Party $party): bool => mb_strtolower(trim($party->institution_name)) === mb_strtolower($name)), 'institution_name', 'La institución ya participa en el convenio.');
        $this->require(! ($payload['is_unlpam'] && $existing->contains('is_unlpam', true)), 'is_unlpam', 'UNLPam ya está registrada como parte.');

        return $agreement->parties()->create([...$payload, 'institution_name' => $name])->id;
    }

    /** @param array<string, mixed> $payload */
    private function representative(Agreement $agreement, array $payload): int
    {
        $party = $agreement->parties()->findOrFail($payload['party_id']);
        $personId = $payload['person_id'] ?? Person::create($payload['person'])->id;
        $this->require(! $party->representatives()->where('person_id', $personId)->where('role_title', $payload['role_title'])->exists(), 'person_id', 'Ese firmante y cargo ya están registrados.');

        return Representative::create(['party_id' => $party->id, 'person_id' => $personId, 'role_title' => $payload['role_title']])->id;
    }

    /** @param array{content: string} $payload */
    private function observation(User $actor, Agreement $agreement, array $payload): int
    {
        $this->require(trim($payload['content']) !== '', 'content', 'La observación es obligatoria.');

        return Observation::create(['agreement_id' => $agreement->id, 'user_id' => $actor->id, 'content' => trim($payload['content']), 'status' => 'pending'])->id;
    }

    /** @param array<string, mixed> $payload */
    private function link(User $actor, Agreement $agreement, array $payload): int
    {
        $target = Agreement::query()->forUser($actor)->findOrFail($payload['linked_agreement_id']);
        Gate::forUser($actor)->authorize('view', $target);
        $type = LinkType::from($payload['link_type']);
        $this->require($type !== LinkType::RelacionadoCon, 'link_type', 'Las asociaciones generales están fuera del alcance de esta entrega.');
        $this->require(! $agreement->links()->where('link_type', '<>', LinkType::RelacionadoCon->value)->exists(),
            'linked_agreement_id', 'El convenio ya tiene un antecedente. Solo se admite uno.');
        $this->require($agreement->id !== $target->id, 'linked_agreement_id', 'El instrumento no puede ser su propio vínculo.');

        if ($type === LinkType::EspecificoDe) {
            $this->require(str_starts_with($agreement->type->code, 'especifico_')
                && str_starts_with($target->type->code, 'marco_')
                && $agreement->type->category === $target->type->category,
                'link_type', 'El específico debe vincularse a un marco de la misma categoría.');
        }
        if ($type === LinkType::AdendaDe) {
            $this->require($agreement->type->code === 'adenda', 'link_type', 'Solo una adenda puede utilizar adenda_de.');
            $this->require(! $agreement->links()->where('link_type', $type->value)->exists(), 'link_type', 'La adenda ya tiene un instrumento modificado.');
        }
        if (in_array($type, [LinkType::RenovacionDe, LinkType::SustituyeA], true)) {
            $this->require($agreement->type->category === $target->type->category, 'link_type', 'Los antecedentes deben tener una categoría compatible.');
        }

        $from = $agreement->id;
        $to = $target->id;
        $this->require(! AgreementLink::query()->where('agreement_id', $from)
            ->where('linked_agreement_id', $to)->where('link_type', $type->value)->exists(),
            'link_type', 'El vínculo ya existe.');

        if ($type !== LinkType::RelacionadoCon) {
            $cycle = DB::selectOne(<<<'SQL'
                WITH RECURSIVE ancestors(id) AS (
                    SELECT ? UNION
                    SELECT l.linked_agreement_id FROM agreement_links l
                    JOIN ancestors a ON l.agreement_id = a.id
                    WHERE l.link_type <> 'relacionado_con'
                ) SELECT id FROM ancestors WHERE id = ? LIMIT 1
                SQL, [$to, $from]);
            $this->require($cycle === null, 'linked_agreement_id', 'El vínculo produciría un ciclo de antecedentes.');
        }

        $link = AgreementLink::create(['agreement_id' => $from, 'linked_agreement_id' => $to, 'link_type' => $type]);

        return $link->id;
    }

    /** @param array{status: string, reason: string, signed_at?: string} $payload */
    private function transition(User $actor, Agreement $agreement, array $payload): int
    {
        $target = AgreementStatus::from($payload['status']);
        $from = $agreement->status;
        $this->require($from->canTransitionTo($target), 'status', 'La transición no está permitida.');
        $allowed = $actor->isAdmin() || match ($from) {
            AgreementStatus::Draft => $actor->isGestor(),
            AgreementStatus::Review => $actor->isRevisor(),
            AgreementStatus::Approved => $target === AgreementStatus::Signed ? $actor->isGestor() : $actor->isRevisor(),
            default => false,
        };
        abort_unless($allowed, 403);
        $this->require(trim($payload['reason']) !== '', 'reason', 'El fundamento es obligatorio.');
        if ($target === AgreementStatus::Approved) {
            $parties = $agreement->parties()->get();
            $institutions = $parties->map(fn ($party): string => mb_strtolower(trim($party->institution_name)))->unique();
            $this->require($institutions->count() >= 2 && $parties->contains('is_unlpam', true), 'status', 'Se necesitan dos instituciones distintas, incluida UNLPam.');
            $this->require(! $agreement->observations()->where('status', 'pending')->exists(), 'status', 'Hay observaciones pendientes.');
        }
        if (in_array($target, [AgreementStatus::Completed, AgreementStatus::Abandoned], true)) {
            abort_unless($actor->isAdmin(), 403);
            $date = CarbonImmutable::parse($payload['effective_at'], 'America/Argentina/Buenos_Aires')->startOfDay();
            $this->require($date->lessThanOrEqualTo(CarbonImmutable::today('America/Argentina/Buenos_Aires')), 'effective_at', 'La fecha efectiva no puede ser futura.');
            $this->require($agreement->started_at === null || $date->toDateString() >= $agreement->started_at->toDateString(), 'effective_at', 'La finalización no puede ser anterior al inicio de vigencia.');
            $agreement->ended_at = $date->toDateString();
        }
        if ($target === AgreementStatus::Signed) {
            if (isset($payload['signed_at'])) {
                $agreement->signed_at = $payload['signed_at'];
            }
            $this->require($agreement->signed_at !== null, 'signed_at', 'Registrá la fecha de firma antes de confirmar.');
        }
        $agreement->status = $target;
        $agreement->save();
        StatusTransition::create([
            'agreement_id' => $agreement->id, 'from_status' => $from->value,
            'to_status' => $target->value, 'user_id' => $actor->id, 'reason' => trim($payload['reason']),
            'effective_at' => $payload['effective_at'] ?? null,
        ]);

        return $agreement->id;
    }

    private function require(bool $condition, string $field, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /** @param array<string, mixed> $value
     * @return array<string, mixed>
     */
    private function canonicalize(array $value): array
    {
        ksort($value);
        foreach ($value as &$item) {
            if (is_array($item)) {
                $item = $this->canonicalize($item);
            }
        }

        return $value;
    }
}

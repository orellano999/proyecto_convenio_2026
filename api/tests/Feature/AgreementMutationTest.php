<?php

namespace Tests\Feature;

use App\Enums\AgreementStatus;
use App\Enums\Role;
use App\Models\Agreement;
use App\Models\AgreementType;
use App\Models\Person;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AgreementMutationTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Agreement $agreement;

    protected function setUp(): void
    {
        parent::setUp();
        $unit = Unit::create(['name' => 'Ingeniería', 'code' => 'FING', 'type' => 'facultad']);
        $this->actor = User::factory()->create(['role' => Role::Gestor, 'unit_id' => $unit->id])->refresh();
        $type = AgreementType::create(['name' => 'Marco', 'code' => 'marco_colaboracion', 'category' => 'colaboracion']);
        $this->agreement = Agreement::create([
            'code' => 'C-1', 'title' => 'Original', 'type_id' => $type->id,
            'unit_id' => $unit->id, 'created_by' => $this->actor->id,
        ])->refresh();
        $this->actingAs($this->actor, 'sanctum');
    }

    public function test_a_stale_edit_cannot_overwrite_a_committed_change(): void
    {
        $this->patchJson($this->path(), $this->envelope() + ['title' => 'Primero'])
            ->assertOk()->assertJsonPath('version', 2);
        $this->patchJson($this->path(), $this->envelope() + ['title' => 'Obsoleto'])->assertConflict();
        $this->assertSame('Primero', $this->agreement->fresh()->title);
        $this->assertDatabaseCount('audit_logs', 2);
        $this->assertDatabaseCount('mutation_conflicts', 1);
        $this->assertDatabaseCount('mutation_receipts', 1);
    }

    public function test_search_and_csv_apply_filters_before_pagination_and_respect_unit_scope(): void
    {
        $this->agreement->update(['title' => '=Informe; "2027" y anexos', 'expires_at' => '2027-01-31']);
        $other = Unit::create(['name' => 'Otra', 'code' => 'OTRA', 'type' => 'facultad']);
        $hidden = $this->agreement->replicate();
        $hidden->fill(['unit_id' => $other->id, 'code' => 'SECRETO'])->save();
        for ($i = 0; $i < 16; $i++) {
            $copy = $this->agreement->replicate();
            $copy->fill(['code' => 'COPIA-'.$i, 'title' => 'Otro título'])->save();
        }
        $query = http_build_query(['status' => 'draft', 'type_id' => $this->agreement->type_id,
            'unit_id' => $this->actor->unit_id, 'expires_from' => '2027-01-31', 'expires_to' => '2027-01-31']);
        $this->getJson('/api/v1/agreements?'.$query.'&search=anexos')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.code', 'C-1');
        $this->getJson('/api/v1/agreements?unit_id='.$other->id)->assertOk()->assertJsonPath('meta.total', 0);
        $response = $this->get('/api/v1/agreements/export/csv?expires_from=2027-01-31')->assertOk()
            ->assertDownload('convenios.csv');
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $response->streamedContent());
        rewind($stream);
        $this->assertSame("\xEF\xBB\xBF", fread($stream, 3));
        $rows = [];
        while (($row = fgetcsv($stream, null, ';', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);
        $this->assertSame(['Código', 'Título', 'Estado', 'Vencimiento'], array_shift($rows));
        $this->assertCount(17, $rows);
        $this->assertNotContains('SECRETO', array_column($rows, 0));
        $this->assertContains("'=Informe; \"2027\" y anexos", array_column($rows, 1));
        $this->getJson('/api/v1/agreements?expires_from=2027-02-01&expires_to=2027-01-31')
            ->assertUnprocessable()->assertJsonValidationErrors('expires_to');
    }

    public function test_retry_returns_the_original_receipt_but_a_new_operation_allows_another_participation(): void
    {
        $person = Person::create(['first_name' => 'Ana', 'last_name' => 'Prueba']);
        $data = $this->envelope() + ['person_id' => $person->id, 'role' => 'pasante'];
        $first = $this->postJson($this->path('/people'), $data)->assertOk()->json();
        $this->postJson($this->path('/people'), $data)->assertOk()->assertExactJson($first);
        $second = $this->postJson($this->path('/people'), $this->envelope(2) + ['person_id' => $person->id, 'role' => 'pasante'])
            ->assertOk()->assertJsonPath('version', 3)->json();
        $this->assertNotSame($first['resource_id'], $second['resource_id']);
        $this->assertDatabaseCount('agreement_people', 2);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_an_operation_id_cannot_be_reused_with_a_different_body(): void
    {
        $data = $this->envelope();
        $this->patchJson($this->path(), $data + ['title' => 'Primero'])->assertOk();
        $this->patchJson($this->path(), $data + ['title' => 'Distinto'])->assertConflict();
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_general_associations_are_rejected_without_mutations(): void
    {
        $target = $this->another('C-2');
        $this->postJson($this->path('/links'), $this->envelope() + ['linked_agreement_id' => $target->id, 'link_type' => 'relacionado_con'])->assertUnprocessable();
        $this->assertSame(1, $target->fresh()->version);
        $this->assertSame(1, $this->agreement->fresh()->version);
        $this->assertDatabaseCount('agreement_links', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_mixed_ancestry_cycle_is_rejected_without_changing_version_or_audit(): void
    {
        $b = $this->another('C-2');
        $c = $this->another('C-3');
        DB::table('agreement_links')->insert([
            ['agreement_id' => $this->agreement->id, 'linked_agreement_id' => $b->id, 'link_type' => 'renovacion_de'],
            ['agreement_id' => $b->id, 'linked_agreement_id' => $c->id, 'link_type' => 'sustituye_a'],
        ]);
        $this->postJson('/api/v1/agreements/'.$c->id.'/links', $this->envelope() + ['linked_agreement_id' => $this->agreement->id, 'link_type' => 'renovacion_de'])->assertUnprocessable();
        $this->assertSame(1, $c->fresh()->version);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('mutation_receipts', 0);
    }

    public function test_associations_do_not_create_false_ancestry_cycles(): void
    {
        $target = $this->another('C-2');
        $migration = require database_path('migrations/2026_11_13_120000_limit_agreement_antecedents.php');
        $migration->down();
        DB::table('agreement_links')->insert(['agreement_id' => $target->id, 'linked_agreement_id' => $this->agreement->id, 'link_type' => 'relacionado_con']);
        $migration->up();
        $this->getJson($this->path('/links'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/agreements/'.$target->id.'/links')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson($this->path('/links'), $this->envelope() + ['linked_agreement_id' => $target->id, 'link_type' => 'renovacion_de'])->assertOk();
        $this->assertDatabaseCount('agreement_links', 2);
    }

    public function test_database_rejects_ancestry_cycles_even_without_eloquent(): void
    {
        $target = $this->another('C-2');
        DB::table('agreement_links')->insert(['agreement_id' => $this->agreement->id, 'linked_agreement_id' => $target->id, 'link_type' => 'renovacion_de']);
        $this->expectException(QueryException::class);
        DB::table('agreement_links')->insert(['agreement_id' => $target->id, 'linked_agreement_id' => $this->agreement->id, 'link_type' => 'sustituye_a']);
    }

    public function test_audit_failure_rolls_back_the_edit_and_receipt(): void
    {
        DB::unprepared("CREATE TRIGGER test_audit_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'test'); END");
        $this->patchJson($this->path(), $this->envelope() + ['title' => 'Fallida'])->assertStatus(500);
        $this->assertSame('Original', $this->agreement->fresh()->title);
        $this->assertSame(1, $this->agreement->fresh()->version);
        $this->assertDatabaseCount('mutation_receipts', 0);
    }

    public function test_database_rejects_general_associations_even_without_eloquent(): void
    {
        $target = $this->another('C-2');
        $this->expectException(QueryException::class);
        DB::table('agreement_links')->insert(['agreement_id' => $target->id, 'linked_agreement_id' => $this->agreement->id, 'link_type' => 'relacionado_con']);
    }

    public function test_database_checks_cycles_when_a_link_is_updated(): void
    {
        $b = $this->another('C-2');
        $c = $this->another('C-3');
        DB::table('agreement_links')->insert(['agreement_id' => $this->agreement->id, 'linked_agreement_id' => $b->id, 'link_type' => 'renovacion_de']);
        $id = DB::table('agreement_links')->insertGetId(['agreement_id' => $b->id, 'linked_agreement_id' => $c->id, 'link_type' => 'sustituye_a']);
        $this->expectException(QueryException::class);
        DB::table('agreement_links')->where('id', $id)->update(['linked_agreement_id' => $this->agreement->id]);
    }

    public function test_a_readable_receipt_is_not_returned_after_access_is_revoked(): void
    {
        $data = $this->envelope() + ['title' => 'Primero'];
        $this->patchJson($this->path(), $data)->assertOk();
        $this->actor->update(['unit_id' => null]);
        $this->patchJson($this->path(), $data)->assertNotFound();
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_signature_date_can_be_registered_with_the_signature_transition(): void
    {
        $this->agreement->update(['status' => AgreementStatus::Approved]);
        $this->patchJson($this->path('/status'), $this->envelope() + [
            'status' => 'signed', 'reason' => 'Firma registrada', 'signed_at' => '2026-11-01',
        ])->assertOk()->assertJsonPath('status', 'signed');
        $this->assertSame('2026-11-01', $this->agreement->fresh()->signed_at->toDateString());
        $this->assertDatabaseCount('status_transitions', 1);
    }

    public function test_status_transition_requires_a_nonempty_reason(): void
    {
        $this->patchJson($this->path('/status'), $this->envelope() + ['status' => 'review', 'reason' => '   '])
            ->assertUnprocessable();
        $this->assertSame(1, $this->agreement->fresh()->version);
        $this->assertDatabaseCount('status_transitions', 0);
    }

    public function test_a_reviewer_can_approve_and_the_transition_is_audited_atomically(): void
    {
        $this->agreement->update(['status' => AgreementStatus::Review]);
        $this->agreement->parties()->create(['institution_name' => 'UNLPam', 'is_unlpam' => true]);
        $this->agreement->parties()->create(['institution_name' => 'Empresa', 'is_unlpam' => false]);
        $this->actor->update(['role' => Role::Revisor]);
        $this->patchJson($this->path('/status'), $this->envelope() + ['status' => 'approved', 'reason' => 'Documentación revisada'])
            ->assertOk()->assertJsonPath('status', 'approved')->assertJsonPath('version', 2);
        $this->assertDatabaseHas('status_transitions', ['agreement_id' => $this->agreement->id, 'reason' => 'Documentación revisada']);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_admin_cannot_approve_without_the_required_parties(): void
    {
        $this->actor->update(['role' => Role::Admin]);
        $this->agreement->update(['status' => AgreementStatus::Review]);
        $this->patchJson($this->path('/status'), $this->envelope() + ['status' => 'approved', 'reason' => 'Intento'])
            ->assertUnprocessable();
        $this->assertSame(AgreementStatus::Review, $this->agreement->fresh()->status);
        $this->assertSame(1, $this->agreement->fresh()->version);
        $this->assertDatabaseCount('status_transitions', 0);
    }

    public function test_foreign_unit_and_protected_fields_are_rejected(): void
    {
        $unit = Unit::create(['name' => 'Otra', 'code' => 'OTHER', 'type' => 'facultad']);
        $target = $this->another('C-2');
        $target->update(['unit_id' => $unit->id]);
        $this->patchJson('/api/v1/agreements/'.$target->id, $this->envelope() + ['title' => 'Ajeno'])->assertNotFound();
        $this->postJson($this->path('/links'), $this->envelope() + ['linked_agreement_id' => $target->id, 'link_type' => 'renovacion_de'])->assertNotFound();
        $this->patchJson($this->path(), $this->envelope() + ['unit_id' => $unit->id])->assertUnprocessable();
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_only_one_antecedent_is_allowed_and_retries_remain_idempotent(): void
    {
        $target = $this->another('C-2');
        $other = $this->another('C-3');
        $data = $this->envelope() + ['linked_agreement_id' => $target->id, 'link_type' => 'renovacion_de'];
        $first = $this->postJson($this->path('/links'), $data)->assertOk()->json();
        $this->postJson($this->path('/links'), $data)->assertOk()->assertExactJson($first);
        $this->postJson($this->path('/links'), $this->envelope(2) + ['linked_agreement_id' => $other->id, 'link_type' => 'sustituye_a'])
            ->assertUnprocessable();
        $this->getJson($this->path('/links'))->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(2, $this->agreement->fresh()->version);
        $this->assertSame(1, $target->fresh()->version);
        $this->assertDatabaseCount('agreement_links', 1);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_database_rejects_multiple_antecedents(): void
    {
        $target = $this->another('C-2');
        $other = $this->another('C-3');
        DB::table('agreement_links')->insert(['agreement_id' => $this->agreement->id, 'linked_agreement_id' => $target->id, 'link_type' => 'renovacion_de']);
        $this->expectException(QueryException::class);
        DB::table('agreement_links')->insert(['agreement_id' => $this->agreement->id, 'linked_agreement_id' => $other->id, 'link_type' => 'sustituye_a']);
    }

    public function test_database_rejects_moving_an_antecedent_to_a_convenio_that_already_has_one(): void
    {
        $target = $this->another('C-2');
        $other = $this->another('C-3');
        DB::table('agreement_links')->insert(['agreement_id' => $this->agreement->id, 'linked_agreement_id' => $target->id, 'link_type' => 'renovacion_de']);
        $id = DB::table('agreement_links')->insertGetId(['agreement_id' => $other->id, 'linked_agreement_id' => $target->id, 'link_type' => 'sustituye_a']);
        $this->expectException(QueryException::class);
        DB::table('agreement_links')->where('id', $id)->update(['agreement_id' => $this->agreement->id]);
    }

    public function test_workspace_catalogs_creation_and_audit_respect_unit_scope(): void
    {
        $other = Unit::create(['name' => 'Otra', 'code' => 'OTRA', 'type' => 'facultad']);
        $this->getJson('/api/v1/catalogs')->assertOk()->assertJsonCount(1, 'units')->assertJsonPath('units.0.id', $this->actor->unit_id);
        $body = ['code' => 'NUEVO', 'title' => 'Nuevo', 'unit_id' => $this->actor->unit_id, 'type_id' => $this->agreement->type_id, 'expires_at' => '2027-01-01'];
        $this->postJson('/api/v1/agreements', [...$body, 'unit_id' => $other->id])->assertUnprocessable();
        $this->postJson('/api/v1/agreements', $body)->assertCreated()->assertJsonPath('data.status', 'draft');
        $this->postJson('/api/v1/agreements', $body)->assertUnprocessable();
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_new_person_participation_is_atomic_and_retry_does_not_duplicate_person(): void
    {
        $body = $this->envelope() + ['person' => ['first_name' => 'Ana', 'last_name' => 'Prueba'], 'role' => 'pasante'];
        $this->postJson($this->path('/people'), $body)->assertOk()->assertJsonPath('version', 2);
        $this->postJson($this->path('/people'), $body)->assertOk();
        $this->assertDatabaseCount('people', 1);
        $this->assertDatabaseCount('agreement_people', 1);
        $this->getJson($this->path('/people'))->assertOk()->assertJsonPath('data.0.person.first_name', 'Ana');
        $this->getJson($this->path('/candidates'))->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_observations_require_review_permission_and_resolution_is_versioned_and_audited(): void
    {
        $this->postJson($this->path('/observations'), $this->envelope() + ['content' => 'Revisar fechas'])->assertForbidden();
        $this->agreement->update(['status' => AgreementStatus::Review]);
        $reviewer = User::factory()->create(['role' => Role::Revisor, 'unit_id' => $this->actor->unit_id])->refresh();
        $this->actingAs($reviewer, 'sanctum');
        $body = $this->envelope() + ['content' => 'Revisar fechas'];
        $result = $this->postJson($this->path('/observations'), $body)->assertOk()->assertJsonPath('version', 2)->json();
        $this->postJson($this->path('/observations'), $body)->assertOk();
        $this->actingAs($this->actor, 'sanctum');
        $path = $this->path('/observations/'.$result['resource_id'].'/resolve');
        $this->postJson($path, $this->envelope() + ['resolution_response' => 'Corregido'])->assertConflict();
        $this->postJson($path, $this->envelope(2) + ['resolution_response' => 'Corregido'])->assertOk()->assertJsonPath('version', 3);
        $this->getJson($this->path('/observations'))->assertOk()->assertJsonPath('data.0.status', 'resolved')->assertJsonPath('data.0.resolution_response', 'Corregido');
        $this->assertDatabaseCount('observations', 1);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_workspace_lists_do_not_expose_another_unit(): void
    {
        $other = Unit::create(['name' => 'Otra', 'code' => 'OTRA', 'type' => 'facultad']);
        $this->agreement->update(['unit_id' => $other->id]);
        foreach (['people', 'observations', 'candidates'] as $section) {
            $this->getJson($this->path('/'.$section))->assertNotFound();
        }
    }

    public function test_stale_observation_is_preserved_and_admin_can_apply_it_once(): void
    {
        $this->actor->update(['role' => Role::Admin]);
        $this->postJson($this->path('/observations'), $this->envelope() + ['content' => 'Primera'])->assertOk();
        $proposal = $this->postJson($this->path('/observations'), $this->envelope() + ['content' => 'Segunda'])->assertConflict()->json();
        $this->assertDatabaseCount('observations', 1);
        $body = $this->envelope(2) + ['decision' => 'apply_proposal', 'reason' => 'Es pertinente'];
        $path = $this->path('/conflicts/'.$proposal['conflict_id'].'/resolve');
        $this->postJson($path, $body)->assertOk()->assertJsonPath('version', 3);
        $this->postJson($path, $body)->assertOk();
        $this->assertDatabaseCount('observations', 2);
        $this->assertDatabaseHas('observations', ['content' => 'Segunda', 'user_id' => $this->actor->id]);
        $this->agreement->update(['status' => AgreementStatus::Signed, 'signed_at' => now()]);
        $this->postJson($this->path('/observations'), $this->envelope(3) + ['content' => 'Fuera de revisión'])->assertUnprocessable();
    }

    public function test_parties_and_representatives_are_versioned_and_cannot_cross_agreements(): void
    {
        $body = $this->envelope() + ['institution_name' => 'UNLPam', 'is_unlpam' => true];
        $party = $this->postJson($this->path('/parties'), $body)->assertOk()->assertJsonPath('version', 2)->json('resource_id');
        $this->postJson($this->path('/parties'), $body)->assertOk();
        $this->postJson($this->path('/parties'), $this->envelope(2) + ['institution_name' => 'Facultad', 'is_unlpam' => true])->assertUnprocessable();
        $representative = $this->envelope(2) + ['party_id' => $party, 'person' => ['first_name' => 'Ana', 'last_name' => 'Prueba'], 'role_title' => 'Decana'];
        $this->postJson($this->path('/representatives'), $representative)->assertOk()->assertJsonPath('version', 3);
        $this->postJson($this->path('/representatives'), $representative)->assertOk();
        $this->assertDatabaseCount('people', 1);
        $this->assertDatabaseCount('representatives', 1);
        $other = $this->another('OTRO');
        $this->postJson('/api/v1/agreements/'.$other->id.'/representatives', [...$representative, ...$this->envelope()])->assertNotFound();
        $this->assertSame(1, $other->fresh()->version);
        $this->getJson($this->path('/workflow'))->assertOk()->assertJsonPath('parties.0.representatives.0.person.first_name', 'Ana');
        $this->agreement->update(['status' => AgreementStatus::Review]);
        $this->postJson($this->path('/parties'), $this->envelope(3) + ['institution_name' => 'Otra', 'is_unlpam' => false])->assertUnprocessable();
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_completion_requires_admin_reason_and_effective_date_and_preserves_it_when_archived(): void
    {
        $this->travelTo(Carbon::parse('2026-11-16 15:00:00'));
        $this->agreement->update(['status' => AgreementStatus::Signed, 'started_at' => '2026-01-01', 'signed_at' => '2026-01-10']);
        $body = $this->envelope() + ['status' => 'completed', 'reason' => 'Graduación; objetivos cumplidos', 'effective_at' => '2026-11-15'];
        $this->patchJson($this->path('/status'), $body)->assertForbidden();
        $this->actor->update(['role' => Role::Admin]);
        $this->patchJson($this->path('/status'), array_diff_key($body, ['effective_at' => true]))->assertUnprocessable();
        $this->patchJson($this->path('/status'), [...$body, 'effective_at' => '2026-11-17'])->assertUnprocessable();
        $this->patchJson($this->path('/status'), [...$body, 'effective_at' => '2025-12-31'])->assertUnprocessable();
        $this->patchJson($this->path('/status'), [...$body, 'reason' => ' '])->assertUnprocessable();
        $this->patchJson($this->path('/status'), $body)->assertOk()->assertJsonPath('status', 'completed')->assertJsonPath('version', 2);
        $this->patchJson($this->path('/status'), $body)->assertOk();
        $this->assertDatabaseCount('status_transitions', 1);
        $this->assertDatabaseHas('status_transitions', ['to_status' => 'completed', 'effective_at' => '2026-11-15', 'reason' => $body['reason']]);
        $this->patchJson($this->path('/status'), $this->envelope(2) + ['status' => 'archived', 'reason' => 'Archivo administrativo'])->assertOk();
        $this->getJson($this->path())->assertOk()->assertJsonPath('data.ended_at', '2026-11-15');
        $this->getJson($this->path('/workflow'))->assertOk()->assertJsonPath('transitions.0.to_status', 'archived');
    }

    public function test_abandonment_does_not_modify_antecedent_and_is_not_available_before_signature(): void
    {
        $this->actor->update(['role' => Role::Admin]);
        $body = $this->envelope() + ['status' => 'abandoned', 'reason' => 'Interrupción de actividades confirmada', 'effective_at' => '2026-01-01'];
        $this->patchJson($this->path('/status'), $body)->assertUnprocessable();
        $this->agreement->update(['status' => AgreementStatus::Signed]);
        $parent = $this->another('ANTECEDENTE');
        DB::table('agreement_links')->insert(['agreement_id' => $this->agreement->id, 'linked_agreement_id' => $parent->id, 'link_type' => 'renovacion_de']);
        $this->patchJson($this->path('/status'), $body)->assertOk()->assertJsonPath('status', 'abandoned');
        $this->assertSame(1, $parent->fresh()->version);
        $this->assertSame(AgreementStatus::Draft, $parent->fresh()->status);
    }

    public function test_expiry_day_is_inclusive_and_requires_admin_confirmation_afterwards(): void
    {
        $this->travelTo(Carbon::parse('2026-11-16 02:00:00', 'UTC'));
        $this->agreement->update(['status' => AgreementStatus::Signed, 'expires_at' => '2026-11-15']);
        $this->getJson($this->path())->assertOk()->assertJsonPath('data.awaiting_completion', false);
        $this->travelTo(Carbon::parse('2026-11-16 03:01:00', 'UTC'));
        $this->getJson($this->path())->assertOk()->assertJsonPath('data.awaiting_completion', true)->assertJsonPath('data.status', 'signed');
        $this->agreement->update(['expires_at' => null]);
        $this->getJson($this->path())->assertOk()->assertJsonPath('data.awaiting_completion', false);
    }

    public function test_sqlite_rejects_completion_without_effective_date(): void
    {
        $this->expectException(QueryException::class);
        DB::table('agreements')->where('id', $this->agreement->id)->update(['status' => 'completed']);
    }

    private function another(string $code): Agreement
    {
        return Agreement::create([
            'code' => $code, 'title' => $code, 'type_id' => $this->agreement->type_id,
            'unit_id' => $this->agreement->unit_id, 'created_by' => $this->actor->id,
        ])->refresh();
    }

    /** @return array{version: int, operation_id: string} */
    private function envelope(int $version = 1): array
    {
        return ['version' => $version, 'operation_id' => (string) Str::uuid()];
    }

    private function path(string $suffix = ''): string
    {
        return '/api/v1/agreements/'.$this->agreement->id.$suffix;
    }
}

<?php

namespace Tests\Feature;

use App\Enums\AgreementStatus;
use App\Enums\Role;
use App\Models\Agreement;
use App\Models\AgreementType;
use App\Models\Document;
use App\Models\MutationConflict;
use App\Models\Person;
use App\Models\Unit;
use App\Models\User;
use App\Services\DocumentWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DocumentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    private Agreement $agreement;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $unit = Unit::create(['name' => 'Ingeniería', 'code' => 'FI', 'type' => 'facultad']);
        $this->user = User::factory()->create(['role' => Role::Gestor, 'unit_id' => $unit->id])->refresh();
        $this->admin = User::factory()->create(['role' => Role::Admin, 'unit_id' => null])->refresh();
        $type = AgreementType::create(['name' => 'Marco', 'code' => 'marco_colaboracion', 'category' => 'colaboracion']);
        $this->agreement = Agreement::create(['code' => 'DOC-1', 'title' => 'Original', 'type_id' => $type->id, 'unit_id' => $unit->id, 'created_by' => $this->user->id])->refresh();
        $this->actingAs($this->user, 'sanctum');
    }

    public function test_consulta_can_submit_to_an_archived_agreement_but_only_admin_can_review(): void
    {
        $this->user->update(['role' => Role::Consulta]);
        $this->agreement->update(['status' => AgreementStatus::Archived]);
        $id = $this->upload()->assertOk()->assertJsonPath('version', 2)->json('resource_id');
        $document = Document::findOrFail($id);
        $this->assertSame('pending', $document->review_status);
        $this->assertSame(hash('sha256', $this->pdfContent('original')), $document->sha256_hash);
        Storage::disk('local')->assertExists($document->stored_path);
        $this->review($id, 'approved')->assertForbidden();
        $this->actingAs($this->admin, 'sanctum');
        $this->review($id, 'approved')->assertOk()->assertJsonPath('version', 3);
        $this->assertSame('approved', $document->fresh()->review_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document_review', 'user_id' => $this->admin->id]);
    }

    public function test_upload_retry_does_not_duplicate_files_and_changed_content_cannot_reuse_operation(): void
    {
        $operation = (string) Str::uuid();
        $first = $this->upload('original', 1, $operation)->assertOk()->json();
        $this->upload('original', 1, $operation)->assertOk()->assertExactJson($first);
        $this->upload('different', 1, $operation)->assertConflict();
        $this->assertDatabaseCount('documents', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->assertSame(2, $this->agreement->fresh()->version);
    }

    public function test_identical_pdf_with_a_new_operation_is_not_duplicated(): void
    {
        $this->upload()->assertOk();
        $this->upload('original', 2)->assertUnprocessable();
        $this->assertDatabaseCount('documents', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_rejection_deletes_file_but_retains_reason_and_metadata_and_is_retryable(): void
    {
        $id = $this->upload()->assertOk()->json('resource_id');
        $document = Document::findOrFail($id);
        $this->actingAs($this->admin, 'sanctum');
        $data = $this->envelope(2) + ['decision' => 'rejected', 'reason' => 'Firma ilegible'];
        $first = $this->patchJson($this->path('/documents/'.$id.'/review'), $data)->assertOk()->json();
        $this->patchJson($this->path('/documents/'.$id.'/review'), $data)->assertOk()->assertExactJson($first);
        Storage::disk('local')->assertMissing($document->stored_path);
        $this->assertDatabaseHas('documents', ['id' => $id, 'review_reason' => 'Firma ilegible', 'review_status' => 'rejected']);
        $this->getJson($this->path('/documents/'.$id.'/download'))->assertNotFound();
    }

    public function test_review_of_an_approved_file_cannot_delete_it(): void
    {
        $id = $this->upload()->assertOk()->json('resource_id');
        $this->actingAs($this->admin, 'sanctum');
        $this->review($id, 'approved')->assertOk();
        $this->review($id, 'rejected')->assertUnprocessable();
        Storage::disk('local')->assertExists(Document::findOrFail($id)->stored_path);
    }

    public function test_download_is_private_audited_and_scoped_to_agreement(): void
    {
        $id = $this->upload()->assertOk()->json('resource_id');
        $this->getJson($this->path('/documents'))->assertOk()->assertJsonMissingPath('data.0.stored_path');
        $this->get($this->path('/documents/'.$id.'/download'))->assertOk()->assertDownload('documento.pdf');
        $this->assertDatabaseHas('audit_logs', ['action' => 'document_download', 'model_id' => $id]);
        $other = Unit::create(['name' => 'Otra', 'code' => 'OT', 'type' => 'facultad']);
        $this->user->update(['unit_id' => $other->id]);
        $this->getJson($this->path('/documents/'.$id.'/download'))->assertNotFound();
        $this->getJson($this->path('/documents'))->assertNotFound();
        $this->upload('outside', 2)->assertNotFound();
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_non_pdf_and_oversized_uploads_are_rejected_before_storage(): void
    {
        $this->postJson($this->path('/documents'), $this->envelope(1) + [
            'type' => 'principal', 'file' => UploadedFile::fake()->createWithContent('fake.pdf', 'not a pdf'),
        ])->assertUnprocessable();
        $this->postJson($this->path('/documents'), $this->envelope(1) + [
            'type' => 'principal', 'file' => UploadedFile::fake()->create('large.pdf', 20481, 'application/pdf'),
        ])->assertUnprocessable();
        $this->assertDatabaseCount('documents', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_independent_annexes_and_replacement_keep_approved_history(): void
    {
        $a = $this->upload('annex-a')->assertOk()->json('resource_id');
        $this->actingAs($this->admin, 'sanctum');
        $this->review($a, 'approved')->assertOk();
        $b = $this->upload('annex-b', 3)->assertOk()->json('resource_id');
        $this->review($b, 'approved')->assertOk();
        $replacement = $this->upload('annex-a-v2', 5, null, $a)->assertOk()->json('resource_id');
        $this->review($replacement, 'approved')->assertOk();
        $this->assertSame($a, Document::findOrFail($replacement)->supersedes_id);
        $this->assertNull(Document::findOrFail($b)->supersedes_id);
        $this->assertSame('approved', Document::findOrFail($a)->review_status);
        $this->assertCount(3, Storage::disk('local')->allFiles());
        $this->upload('obsolete-branch', 7, null, $a)->assertUnprocessable();
    }

    public function test_audit_failure_rolls_back_upload_and_removes_unreferenced_file(): void
    {
        DB::unprepared("CREATE TRIGGER test_document_audit_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'test'); END");
        $this->upload()->assertStatus(500);
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame(1, $this->agreement->fresh()->version);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_failed_rejection_audit_does_not_delete_pending_file(): void
    {
        $id = $this->upload()->assertOk()->json('resource_id');
        $this->actingAs($this->admin, 'sanctum');
        DB::unprepared("CREATE TRIGGER test_review_audit_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'test'); END");
        $this->review($id, 'rejected')->assertStatus(500);
        $document = Document::findOrFail($id);
        $this->assertSame('pending', $document->review_status);
        Storage::disk('local')->assertExists($document->stored_path);
        $this->assertSame(2, $this->agreement->fresh()->version);
    }

    public function test_stale_upload_is_preserved_once_until_admin_chooses_current(): void
    {
        $this->agreement->update(['version' => 2]);
        $operation = (string) Str::uuid();
        $id = $this->upload('proposal', 1, $operation)->assertConflict()->json('conflict_id');
        $this->upload('proposal', 1, $operation)->assertConflict()->assertJsonPath('conflict_id', $id);
        $this->assertDatabaseCount('documents', 0);
        $this->assertDatabaseCount('mutation_conflicts', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->getJson($this->path('/conflicts/'.$id))->assertOk()->assertJsonMissingPath('conflict.payload.stored_path')->assertJsonPath('current.version', 2);
        $this->get($this->path('/conflicts/'.$id.'/file'))->assertOk()->assertDownload('documento.pdf');
        $this->resolve($id, 'keep_current', 2)->assertForbidden();
        $this->actingAs($this->admin, 'sanctum');
        $this->resolve($id, 'keep_current', 2)->assertOk()->assertJsonPath('version', 3);
        $this->assertSame('kept_current', MutationConflict::findOrFail($id)->status);
        $this->assertCount(0, Storage::disk('local')->allFiles());
        $this->getJson($this->path('/conflicts/'.$id.'/file'))->assertNotFound();
    }

    public function test_accepting_a_file_proposal_still_requires_document_review(): void
    {
        $this->agreement->update(['version' => 2]);
        $id = $this->upload('proposal', 1)->assertConflict()->json('conflict_id');
        $this->actingAs($this->admin, 'sanctum');
        $this->resolve($id, 'apply_proposal', 2)->assertOk();
        $document = Document::sole();
        $this->assertSame('pending', $document->review_status);
        $this->assertSame($this->user->id, $document->uploaded_by);
        $this->review($document->id, 'approved')->assertOk();
        $this->assertSame('approved', $document->fresh()->review_status);
    }

    public function test_resolution_cannot_overwrite_a_newer_change_and_retry_is_idempotent(): void
    {
        $this->patchJson($this->path(), $this->envelope(1) + ['title' => 'Actual'])->assertOk();
        $id = $this->patchJson($this->path(), $this->envelope(1) + ['title' => 'Propuesta'])->assertConflict()->json('conflict_id');
        $this->actingAs($this->admin, 'sanctum');
        $this->agreement->update(['version' => 3]);
        $this->resolve($id, 'apply_proposal', 2)->assertConflict();
        $this->assertSame('pending', MutationConflict::findOrFail($id)->status);
        $operation = (string) Str::uuid();
        $first = $this->resolve($id, 'apply_proposal', 3, $operation)->assertOk()->json();
        $this->resolve($id, 'apply_proposal', 3, $operation)->assertOk()->assertExactJson($first);
        $this->assertSame('Propuesta', $this->agreement->fresh()->title);
        $this->assertSame(4, $this->agreement->fresh()->version);
    }

    public function test_conflict_details_are_not_visible_to_another_user_or_after_scope_revocation(): void
    {
        $this->agreement->update(['version' => 2]);
        $id = $this->upload('proposal', 1)->assertConflict()->json('conflict_id');
        $other = User::factory()->create(['role' => Role::Gestor, 'unit_id' => $this->user->unit_id])->refresh();
        $this->actingAs($other, 'sanctum');
        $this->getJson($this->path('/conflicts'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->path('/conflicts/'.$id))->assertNotFound();
        $this->getJson($this->path('/conflicts/'.$id.'/file'))->assertNotFound();
        $this->user->update(['unit_id' => null]);
        $this->actingAs($this->user, 'sanctum');
        $this->getJson($this->path('/conflicts/'.$id))->assertNotFound();
    }

    public function test_future_version_is_not_queued_and_file_is_cleaned(): void
    {
        $this->upload('future', 20)->assertConflict();
        $this->assertDatabaseCount('mutation_conflicts', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles());
    }

    public function test_proposal_cannot_bypass_draft_invariant_when_admin_applies_it(): void
    {
        $this->agreement->update(['version' => 2]);
        $id = $this->patchJson($this->path(), $this->envelope(1) + ['title' => 'Propuesta'])->assertConflict()->json('conflict_id');
        $this->agreement->update(['status' => AgreementStatus::Signed, 'version' => 3]);
        $this->actingAs($this->admin, 'sanctum');
        $this->resolve($id, 'apply_proposal', 3)->assertUnprocessable();
        $this->assertSame('Original', $this->agreement->fresh()->title);
        $this->assertSame('pending', MutationConflict::findOrFail($id)->status);
        $this->resolve($id, 'keep_current', 3)->assertOk();
    }

    public function test_scheduled_cleanup_removes_rejected_files_but_keeps_approved_files(): void
    {
        $id = $this->upload()->assertOk()->json('resource_id');
        $document = Document::findOrFail($id);
        $approved = $this->upload('approved', 2)->assertOk()->json('resource_id');
        $this->actingAs($this->admin, 'sanctum');
        $this->review($approved, 'approved')->assertOk();
        $document->update(['review_status' => 'rejected', 'review_reason' => 'Carga incorrecta']);
        $this->artisan('documents:purge-rejected')->assertSuccessful();
        Storage::disk('local')->assertMissing($document->stored_path);
        $this->assertNotNull($document->fresh()->file_deleted_at);
        Storage::disk('local')->assertExists(Document::findOrFail($approved)->stored_path);
    }

    public function test_failed_file_deletion_is_retried_without_losing_rejection_decision(): void
    {
        $id = $this->upload()->assertOk()->json('resource_id');
        $document = Document::findOrFail($id);
        $workflow = \Mockery::mock(DocumentWorkflow::class)->makePartial();
        $workflow->shouldReceive('deleteFile')->once()->andReturn(false);
        $this->app->instance(DocumentWorkflow::class, $workflow);
        $this->actingAs($this->admin, 'sanctum');
        $this->review($id, 'rejected')->assertOk();
        $this->assertSame('rejected', $document->fresh()->review_status);
        $this->assertNull($document->fresh()->file_deleted_at);
        Storage::disk('local')->assertExists($document->stored_path);
        (new DocumentWorkflow)->purgeRejectedFiles();
        Storage::disk('local')->assertMissing($document->stored_path);
        $this->assertNotNull($document->fresh()->file_deleted_at);
    }

    public function test_stale_review_does_not_approve_or_discard_a_document(): void
    {
        $id = $this->upload()->assertOk()->json('resource_id');
        $this->actingAs($this->admin, 'sanctum');
        $this->patchJson($this->path('/documents/'.$id.'/review'), $this->envelope(1) + [
            'decision' => 'rejected', 'reason' => 'Desactualizado',
        ])->assertConflict();
        $document = Document::findOrFail($id);
        $this->assertSame('pending', $document->review_status);
        Storage::disk('local')->assertExists($document->stored_path);
        $this->assertDatabaseCount('mutation_conflicts', 0);
    }

    public function test_resolution_audit_failure_rolls_back_decision_and_keeps_proposed_file(): void
    {
        $this->agreement->update(['version' => 2]);
        $id = $this->upload('proposal', 1)->assertConflict()->json('conflict_id');
        $this->actingAs($this->admin, 'sanctum');
        DB::unprepared("CREATE TRIGGER test_conflict_audit_failure BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(ABORT, 'test'); END");
        $this->resolve($id, 'keep_current', 2)->assertStatus(500);
        $conflict = MutationConflict::findOrFail($id);
        $this->assertSame('pending', $conflict->status);
        Storage::disk('local')->assertExists($conflict->payload['stored_path']);
        $this->assertSame(2, $this->agreement->fresh()->version);
    }

    public function test_participation_conflict_is_applied_only_once_by_admin(): void
    {
        $person = Person::create(['first_name' => 'Ana', 'last_name' => 'Prueba']);
        $this->agreement->update(['version' => 2]);
        $id = $this->postJson($this->path('/people'), $this->envelope(1) + ['person_id' => $person->id, 'role' => 'pasante'])
            ->assertConflict()->json('conflict_id');
        $this->assertDatabaseCount('agreement_people', 0);
        $this->actingAs($this->admin, 'sanctum');
        $this->resolve($id, 'apply_proposal', 2)->assertOk();
        $this->resolve($id, 'apply_proposal', 3)->assertUnprocessable();
        $this->assertDatabaseCount('agreement_people', 1);
    }

    private function upload(string $content = 'original', int $version = 1, ?string $operation = null, ?int $supersedes = null): TestResponse
    {
        return $this->postJson($this->path('/documents'), $this->envelope($version, $operation) + [
            'type' => 'anexo', 'file' => UploadedFile::fake()->createWithContent('documento.pdf', $this->pdfContent($content)),
            'supersedes_id' => $supersedes,
        ]);
    }

    private function pdfContent(string $label): string
    {
        return "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n% ".$label."\n%%EOF\n";
    }

    private function review(int $document, string $decision): TestResponse
    {
        return $this->patchJson($this->path('/documents/'.$document.'/review'), $this->envelope($this->agreement->fresh()->version) + [
            'decision' => $decision, 'reason' => 'Revisión administrativa',
        ]);
    }

    private function resolve(int $conflict, string $decision, int $version, ?string $operation = null): TestResponse
    {
        return $this->postJson($this->path('/conflicts/'.$conflict.'/resolve'), $this->envelope($version, $operation) + [
            'decision' => $decision, 'reason' => 'Alternativas revisadas',
        ]);
    }

    /** @return array{version: int, operation_id: string} */
    private function envelope(int $version, ?string $operation = null): array
    {
        return ['version' => $version, 'operation_id' => $operation ?? (string) Str::uuid()];
    }

    private function path(string $suffix = ''): string
    {
        return '/api/v1/agreements/'.$this->agreement->id.$suffix;
    }
}

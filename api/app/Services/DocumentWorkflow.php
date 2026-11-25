<?php

namespace App\Services;

use App\Models\Agreement;
use App\Models\Document;
use App\Models\MutationConflict;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DocumentWorkflow
{
    /** @param array<string, mixed> $payload */
    public function submit(User $actor, Agreement $agreement, array $payload): int
    {
        if (! empty($payload['supersedes_id'])) {
            $this->validatePredecessor($agreement, (int) $payload['supersedes_id'], $payload['type']);
        }
        if (Document::where('agreement_id', $agreement->id)->where('sha256_hash', $payload['sha256_hash'])
            ->whereIn('review_status', ['pending', 'approved'])->exists()) {
            throw ValidationException::withMessages(['file' => 'Este archivo ya está presentado o aprobado en el convenio.']);
        }
        abort_unless(Storage::disk('local')->exists($payload['stored_path']), 422, 'El archivo propuesto ya no está disponible.');

        return Document::create([
            ...$payload, 'agreement_id' => $agreement->id, 'uploaded_by' => $actor->id, 'review_status' => 'pending',
        ])->id;
    }

    /** @param array<string, mixed> $payload */
    public function review(User $actor, Agreement $agreement, array $payload): int
    {
        abort_unless($actor->isAdmin(), 403);
        if (trim($payload['reason']) === '') {
            throw ValidationException::withMessages(['reason' => 'El fundamento es obligatorio.']);
        }
        $document = Document::where('agreement_id', $agreement->id)->findOrFail($payload['document_id']);
        abort_unless($document->review_status === 'pending', 422, 'El documento ya fue revisado.');
        if ($payload['decision'] === 'approved') {
            abort_unless(Storage::disk('local')->exists($document->stored_path), 422, 'El archivo no está disponible.');
            if ($document->supersedes_id !== null) {
                $this->validatePredecessor($agreement, $document->supersedes_id, $document->type->value);
            }
        }
        $document->update([
            'review_status' => $payload['decision'], 'reviewed_by' => $actor->id,
            'reviewed_at' => now(), 'review_reason' => $payload['reason'],
        ]);

        return $document->id;
    }

    private function validatePredecessor(Agreement $agreement, int $id, string $type): void
    {
        $previous = Document::where('agreement_id', $agreement->id)->findOrFail($id);
        if ($previous->review_status !== 'approved' || $previous->type->value !== $type
            || Document::where('supersedes_id', $id)->where('review_status', 'approved')->exists()) {
            throw ValidationException::withMessages(['supersedes_id' => 'La versión anterior debe ser un documento aprobado vigente de la misma categoría.']);
        }
    }

    /**
     * Deletes only rejected files after the database decision has committed.
     * A failed deletion remains discoverable for the scheduled retry.
     */
    public function purgeRejectedFiles(): void
    {
        Document::where('review_status', 'rejected')->whereNull('file_deleted_at')->each(function (Document $document): void {
            if ($this->deleteFile($document->stored_path)) {
                $document->update(['file_deleted_at' => now()]);
            }
        });
        MutationConflict::where('status', 'kept_current')->where('action', 'document_submit')
            ->whereNull('file_deleted_at')->each(function (MutationConflict $conflict): void {
                if ($this->deleteFile($conflict->payload['stored_path'])) {
                    $conflict->update(['file_deleted_at' => now()]);
                }
            });
    }

    public function deleteFile(string $path): bool
    {
        try {
            return ! Storage::disk('local')->exists($path) || Storage::disk('local')->delete($path);
        } catch (\Throwable $exception) {
            report($exception);

            return false;
        }
    }
}

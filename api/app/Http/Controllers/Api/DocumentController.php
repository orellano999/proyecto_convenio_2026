<?php

namespace App\Http\Controllers\Api;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\Agreement;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\MutationConflict;
use App\Services\AgreementMutator;
use App\Services\DocumentWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function __construct(private AgreementMutator $mutator, private DocumentWorkflow $workflow) {}

    #[OA\Get(path: '/v1/agreements/{agreement}/documents', tags: ['Documentos'], summary: 'Listar documentos y su revisión', security: [['bearerAuth' => []]], parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'Documentos paginados, sin rutas de almacenamiento')])]
    public function index(Request $request, int $agreement): JsonResponse
    {
        $this->visibleAgreement($request, $agreement);

        return response()->json(Document::where('agreement_id', $agreement)->orderByDesc('id')->paginate(25));
    }

    #[OA\Post(
        path: '/v1/agreements/{agreement}/documents', tags: ['Documentos'], summary: 'Presentar PDF privado de hasta 20 MiB para revisión administrativa',
        description: 'Todos los roles con acceso al convenio. supersedes_id identifica una versión anterior aprobada; omitirlo para un anexo independiente. Una versión obsoleta conserva el archivo como propuesta de conflicto y responde 409 con conflict_id. Usar operation_id estable en reintentos.',
        security: [['bearerAuth' => []]], parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(mediaType: 'multipart/form-data', schema: new OA\Schema(required: ['file', 'type', 'version', 'operation_id'], properties: [
            new OA\Property(property: 'file', type: 'string', format: 'binary'),
            new OA\Property(property: 'type', type: 'string', enum: ['principal', 'anexo', 'dictamen', 'resolucion', 'otro']),
            new OA\Property(property: 'version', type: 'integer', minimum: 1),
            new OA\Property(property: 'operation_id', type: 'string', format: 'uuid'),
            new OA\Property(property: 'supersedes_id', type: 'integer', nullable: true),
        ]))), responses: [new OA\Response(response: 200, description: 'Documento pendiente o recibo original'), new OA\Response(response: 409, description: 'Propuesta conservada o reutilización inválida de operation_id'), new OA\Response(response: 422, description: 'Archivo o metadatos inválidos')]
    )]
    public function store(Request $request, int $agreement): JsonResponse
    {
        $this->visibleAgreement($request, $agreement);
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'max:20480'],
            'type' => ['required', Rule::enum(DocumentType::class)],
            'version' => ['required', 'integer', 'min:1'], 'operation_id' => ['required', 'uuid'],
            'supersedes_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $file = $request->file('file');
        abort_unless(file_get_contents($file->getRealPath(), false, null, 0, 5) === '%PDF-', 422, 'El archivo no tiene una cabecera PDF válida.');
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', basename(str_replace('\\', '/', $file->getClientOriginalName())));
        abort_if(mb_strlen($name) > 255, 422, 'El nombre del archivo es demasiado largo.');
        $path = $file->store('documents/'.$agreement, 'local');
        abort_unless(is_string($path), 500, 'No se pudo guardar el archivo.');
        try {
            $result = $this->mutator->execute($request->user(), $agreement, (int) $data['version'], $data['operation_id'], 'document_submit', [
                'type' => $data['type'], 'supersedes_id' => isset($data['supersedes_id']) ? (int) $data['supersedes_id'] : null,
                'original_name' => $name, 'stored_path' => $path, 'mime_type' => 'application/pdf',
                'size_bytes' => $file->getSize(), 'sha256_hash' => hash_file('sha256', $file->getRealPath()),
            ]);

            return response()->json($result, $result['http_status'] ?? 200);
        } finally {
            if (! Document::where('stored_path', $path)->exists()
                && ! MutationConflict::where('payload->stored_path', $path)->exists()) {
                $this->workflow->deleteFile($path);
            }
        }
    }

    #[OA\Patch(
        path: '/v1/agreements/{agreement}/documents/{document}/review', tags: ['Documentos'], summary: 'Aprobar o rechazar un PDF (solo administración)', security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'document', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(allOf: [new OA\Schema(ref: '#/components/schemas/MutationEnvelope'), new OA\Schema(required: ['decision', 'reason'], properties: [new OA\Property(property: 'decision', type: 'string', enum: ['approved', 'rejected']), new OA\Property(property: 'reason', type: 'string')])])),
        responses: [new OA\Response(response: 200, description: 'Revisión auditada; se elimina el archivo rechazado, conservando metadatos'), new OA\Response(response: 403, description: 'Requiere administración'), new OA\Response(response: 409, description: 'Versión obsoleta')]
    )]
    public function review(Request $request, int $agreement, int $document): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'operation_id' => ['required', 'uuid'],
            'decision' => ['required', Rule::in(['approved', 'rejected'])], 'reason' => ['required', 'string', 'max:10000'],
        ]);
        $result = $this->mutator->execute($request->user(), $agreement, (int) $data['version'], $data['operation_id'], 'document_review', [
            'document_id' => $document, 'decision' => $data['decision'], 'reason' => trim($data['reason']),
        ]);
        $this->workflow->purgeRejectedFiles();

        return response()->json($result);
    }

    #[OA\Get(path: '/v1/agreements/{agreement}/documents/{document}/download', tags: ['Documentos'], summary: 'Descargar PDF con autorización y auditoría', security: [['bearerAuth' => []]], parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'document', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'PDF como archivo adjunto'), new OA\Response(response: 404, description: 'Archivo no disponible o fuera de alcance')])]
    public function download(Request $request, int $agreement, int $document): StreamedResponse
    {
        $this->visibleAgreement($request, $agreement);
        $model = Document::where('agreement_id', $agreement)->where('review_status', '<>', 'rejected')->findOrFail($document);
        abort_unless(Storage::disk('local')->exists($model->stored_path), 404);
        AuditLog::create([
            'user_id' => $request->user()->id, 'action' => 'document_download', 'model_type' => Document::class,
            'model_id' => $model->id, 'new_values' => ['agreement_id' => $agreement, 'sha256_hash' => $model->sha256_hash],
        ]);

        return Storage::disk('local')->download($model->stored_path, $model->original_name, [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    private function visibleAgreement(Request $request, int $id): Agreement
    {
        $agreement = Agreement::query()->forUser($request->user())->findOrFail($id);
        $this->authorize('view', $agreement);

        return $agreement;
    }
}

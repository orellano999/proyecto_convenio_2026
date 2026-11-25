<?php

namespace App\Http\Controllers\Api;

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

class MutationConflictController extends Controller
{
    public function __construct(private AgreementMutator $mutator, private DocumentWorkflow $documents) {}

    #[OA\Get(path: '/v1/agreements/{agreement}/conflicts', tags: ['Conflictos'], summary: 'Listar propuestas: administración ve todas; el autor ve las propias', security: [['bearerAuth' => []]], parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'Conflictos paginados')])]
    public function index(Request $request, int $agreement): JsonResponse
    {
        $this->agreement($request, $agreement);
        $items = MutationConflict::where('agreement_id', $agreement)
            ->when(! $request->user()->isAdmin(), fn ($query) => $query->where('user_id', $request->user()->id))
            ->orderByDesc('id')->paginate(25);
        $items->through(fn (MutationConflict $conflict): array => $this->serialize($conflict));

        return response()->json($items);
    }

    #[OA\Get(path: '/v1/agreements/{agreement}/conflicts/{conflict}', tags: ['Conflictos'], summary: 'Consultar propuesta, instantánea al detectar conflicto y estado actual', security: [['bearerAuth' => []]], parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'conflict', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'Alternativas y versión actual que debe enviarse al resolver')])]
    public function show(Request $request, int $agreement, int $conflict): JsonResponse
    {
        $current = $this->agreement($request, $agreement);
        $model = $this->conflict($request, $agreement, $conflict);

        return response()->json([
            'conflict' => $this->serialize($model), 'current' => $current->attributesToArray(),
            'documents' => Document::where('agreement_id', $agreement)->where('review_status', '<>', 'rejected')->get(),
            'participations' => $current->people()->get(),
        ]);
    }

    #[OA\Post(
        path: '/v1/agreements/{agreement}/conflicts/{conflict}/resolve', tags: ['Conflictos'], summary: 'Resolver conflicto con la versión actual (solo administración)',
        description: 'keep_current descarta la propuesta; apply_proposal aplica sus campos conservando los demás. Para archivos, apply_proposal presenta el PDF como pendiente: requiere luego aprobación documental. Toda resolución exige fundamento y operation_id. Si el convenio volvió a cambiar, responde 409 sin resolver.',
        security: [['bearerAuth' => []]], parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'conflict', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(allOf: [new OA\Schema(ref: '#/components/schemas/MutationEnvelope'), new OA\Schema(required: ['decision', 'reason'], properties: [new OA\Property(property: 'decision', type: 'string', enum: ['keep_current', 'apply_proposal']), new OA\Property(property: 'reason', type: 'string')])])),
        responses: [new OA\Response(response: 200, description: 'Resolución auditada'), new OA\Response(response: 403, description: 'Requiere administración'), new OA\Response(response: 409, description: 'La versión actual cambió'), new OA\Response(response: 422, description: 'La propuesta ya no satisface las reglas actuales')]
    )]
    public function resolve(Request $request, int $agreement, int $conflict): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'operation_id' => ['required', 'uuid'],
            'decision' => ['required', Rule::in(['keep_current', 'apply_proposal'])], 'reason' => ['required', 'string', 'max:10000'],
        ]);
        $result = $this->mutator->execute($request->user(), $agreement, (int) $data['version'], $data['operation_id'], 'resolve_conflict', [
            'conflict_id' => $conflict, 'decision' => $data['decision'], 'reason' => $data['reason'],
        ]);
        $this->documents->purgeRejectedFiles();

        return response()->json($result);
    }

    #[OA\Get(path: '/v1/agreements/{agreement}/conflicts/{conflict}/file', tags: ['Conflictos'], summary: 'Descargar el PDF propuesto para comparar las alternativas', security: [['bearerAuth' => []]], parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer')), new OA\Parameter(name: 'conflict', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))], responses: [new OA\Response(response: 200, description: 'PDF privado'), new OA\Response(response: 404, description: 'Propuesta sin archivo disponible')])]
    public function file(Request $request, int $agreement, int $conflict): StreamedResponse
    {
        $this->agreement($request, $agreement);
        $model = $this->conflict($request, $agreement, $conflict);
        abort_unless($model->action === 'document_submit' && $model->status === 'pending', 404);
        $payload = $model->payload;
        abort_unless(Storage::disk('local')->exists($payload['stored_path']), 404);
        AuditLog::create(['user_id' => $request->user()->id, 'action' => 'conflict_file_download', 'model_type' => MutationConflict::class, 'model_id' => $model->id]);

        return Storage::disk('local')->download($payload['stored_path'], $payload['original_name'], [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    private function agreement(Request $request, int $id): Agreement
    {
        $model = Agreement::query()->forUser($request->user())->findOrFail($id);
        $this->authorize('view', $model);

        return $model;
    }

    private function conflict(Request $request, int $agreement, int $id): MutationConflict
    {
        return MutationConflict::where('agreement_id', $agreement)
            ->when(! $request->user()->isAdmin(), fn ($query) => $query->where('user_id', $request->user()->id))->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function serialize(MutationConflict $model): array
    {
        $data = $model->toArray();
        unset($data['payload']['stored_path']);

        return $data;
    }
}

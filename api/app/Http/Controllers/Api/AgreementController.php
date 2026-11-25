<?php

namespace App\Http\Controllers\Api;

use App\Enums\AgreementStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAgreementRequest;
use App\Http\Resources\AgreementResource;
use App\Models\Agreement;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

#[OA\Parameter(parameter: 'search', name: 'search', in: 'query', description: 'Código, título, objeto, resolución o expediente', schema: new OA\Schema(type: 'string', maxLength: 255))]
#[OA\Parameter(parameter: 'status', name: 'status', in: 'query', description: 'Estado del instrumento', schema: new OA\Schema(type: 'string', enum: ['draft', 'review', 'approved', 'signed', 'completed', 'abandoned', 'rescinded', 'archived']))]
#[OA\Parameter(parameter: 'unit_id', name: 'unit_id', in: 'query', description: 'ID de la unidad responsable', schema: new OA\Schema(type: 'integer', minimum: 1))]
#[OA\Parameter(parameter: 'type_id', name: 'type_id', in: 'query', description: 'ID del tipo de instrumento', schema: new OA\Schema(type: 'integer', minimum: 1))]
#[OA\Parameter(parameter: 'expires_from', name: 'expires_from', in: 'query', description: 'Vencimiento desde, inclusive', schema: new OA\Schema(type: 'string', format: 'date'))]
#[OA\Parameter(parameter: 'expires_to', name: 'expires_to', in: 'query', description: 'Vencimiento hasta, inclusive', schema: new OA\Schema(type: 'string', format: 'date'))]
class AgreementController extends Controller
{
    public function show(Request $request, int $agreement): AgreementResource
    {
        $model = Agreement::query()->forUser($request->user())->with(['unit', 'type'])->findOrFail($agreement);
        $this->authorize('view', $model);

        return new AgreementResource($model);
    }

    #[OA\Get(
        path: '/v1/agreements',
        operationId: 'getAgreementsList',
        summary: 'Listar convenios con filtros y paginación',
        security: [['bearerAuth' => []]],
        tags: ['Convenios'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/search'),
            new OA\Parameter(ref: '#/components/parameters/status'),
            new OA\Parameter(ref: '#/components/parameters/unit_id'),
            new OA\Parameter(ref: '#/components/parameters/type_id'),
            new OA\Parameter(ref: '#/components/parameters/expires_from'),
            new OA\Parameter(ref: '#/components/parameters/expires_to'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Listado paginado de convenios'),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Filtros inválidos'),
        ]
    )]
    public function index(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        return AgreementResource::collection($this->filteredAgreements($request)->with(['unit', 'type'])->paginate(15)->withQueryString());
    }

    #[OA\Get(path: '/v1/agreements/export/csv', operationId: 'exportAgreementsCsv',
        summary: 'Descargar como CSV todos los convenios autorizados que coincidan con los filtros',
        security: [['bearerAuth' => []]], tags: ['Convenios'],
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/search'),
            new OA\Parameter(ref: '#/components/parameters/status'),
            new OA\Parameter(ref: '#/components/parameters/unit_id'),
            new OA\Parameter(ref: '#/components/parameters/type_id'),
            new OA\Parameter(ref: '#/components/parameters/expires_from'),
            new OA\Parameter(ref: '#/components/parameters/expires_to'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'CSV del listado', content: new OA\MediaType(mediaType: 'text/csv', schema: new OA\Schema(type: 'string', format: 'binary'))),
            new OA\Response(response: 401, description: 'No autenticado'),
            new OA\Response(response: 422, description: 'Filtros inválidos'),
        ],
    )]
    public function exportCsv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = $this->filteredAgreements($request)->select(['id', 'code', 'title', 'status', 'expires_at']);

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Código', 'Título', 'Estado', 'Vencimiento'], ';', '"', '', "\r\n");
            foreach ($query->lazyByIdDesc(500) as $agreement) {
                $row = [$agreement->code, $agreement->title, $agreement->status->label(), $agreement->expires_at?->format('Y-m-d') ?? ''];
                foreach ($row as $index => $cell) {
                    if (preg_match('/^(?:[\p{Z}\p{C}]*[=+@\-＝＋＠－]|[\t\r\n])/u', $cell)) {
                        $row[$index] = "'".$cell;
                    }
                }
                fputcsv($output, $row, ';', '"', '', "\r\n");
            }
            fclose($output);
        }, 'convenios.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function filteredAgreements(Request $request): Builder
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::enum(AgreementStatus::class)],
            'unit_id' => ['nullable', 'integer', 'min:1'],
            'type_id' => ['nullable', 'integer', 'min:1'],
            'expires_from' => ['nullable', 'date_format:Y-m-d'],
            'expires_to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('expires_from') ? ['after_or_equal:expires_from'] : [])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = Agreement::query()->forUser($request->user())->search($filters['search'] ?? null);
        foreach (['unit_id', 'type_id', 'status'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
        if (isset($filters['expires_from'])) {
            $query->whereDate('expires_at', '>=', $filters['expires_from']);
        }
        if (isset($filters['expires_to'])) {
            $query->whereDate('expires_at', '<=', $filters['expires_to']);
        }

        return $query->orderByDesc('id');
    }

    #[OA\Post(
        path: '/v1/agreements',
        operationId: 'createAgreement',
        summary: 'Crear un nuevo convenio (Borrador)',
        security: [['bearerAuth' => []]],
        tags: ['Convenios'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['code', 'title', 'type_id', 'unit_id'],
                properties: [
                    new OA\Property(property: 'code', type: 'string', example: 'CONV-2026-FING-001'),
                    new OA\Property(property: 'title', type: 'string', example: 'Pasantías con Empresa X'),
                    new OA\Property(property: 'type_id', type: 'integer', example: 1),
                    new OA\Property(property: 'unit_id', type: 'integer', example: 2),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Convenio creado exitosamente'),
            new OA\Response(response: 403, description: 'No autorizado para crear en esta unidad'),
            new OA\Response(response: 422, description: 'Error de validación'),
        ]
    )]
    public function store(StoreAgreementRequest $request): JsonResponse
    {
        // 2. Verificar Policy
        $this->authorize('create', Agreement::class);
        // Si es Gestor, forzar que la unidad sea la suya (evita que cree para otra facultad)
        $unitId = $request->user()->hasGlobalAccess()
            ? $request->input('unit_id')
            : $request->user()->unit_id;
        // 3. Crear registro
        $agreement = DB::transaction(function () use ($request, $unitId): Agreement {
            $agreement = Agreement::create(array_merge($request->validated(), [
                'unit_id' => $unitId,
                'created_by' => $request->user()->id,
                'status' => AgreementStatus::Draft,
                'version' => 1,
            ]));
            AuditLog::create(['user_id' => $request->user()->id, 'action' => 'create', 'model_type' => Agreement::class, 'model_id' => $agreement->id, 'new_values' => $agreement->attributesToArray()]);

            return $agreement;
        });

        return (new AgreementResource($agreement->load(['unit', 'type'])))
            ->response()
            ->setStatusCode(201);
    }
}

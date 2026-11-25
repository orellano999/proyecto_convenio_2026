<?php

namespace App\Http\Controllers\Api;

use App\Enums\AgreementStatus;
use App\Enums\LinkType;
use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateAgreementRequest;
use App\Models\Agreement;
use App\Models\AgreementLink;
use App\Services\AgreementMutator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'MutationEnvelope', type: 'object', required: ['version', 'operation_id'],
    properties: [
        new OA\Property(property: 'version', type: 'integer', minimum: 1, description: 'Versión que leyó el cliente.'),
        new OA\Property(property: 'operation_id', type: 'string', format: 'uuid', description: 'UUID estable en reintentos. Usar uno nuevo para una nueva operación.'),
    ]
)]
#[OA\Schema(
    schema: 'MutationResult', type: 'object',
    properties: [
        new OA\Property(property: 'agreement_id', type: 'integer'),
        new OA\Property(property: 'resource_id', type: 'integer'),
        new OA\Property(property: 'version', type: 'integer'),
        new OA\Property(property: 'status', type: 'string'),
    ]
)]
#[OA\Schema(
    schema: 'MutationConflictResult', type: 'object',
    description: 'Una propuesta con versión anterior se conserva sin modificar el convenio. Administración la resuelve desde /agreements/{agreement}/conflicts/{conflict}/resolve. Los reintentos usan la misma operation_id; versiones futuras o reutilizaciones inválidas responden 409 sin crear propuesta.',
    properties: [
        new OA\Property(property: 'message', type: 'string'),
        new OA\Property(property: 'agreement_id', type: 'integer'),
        new OA\Property(property: 'version', type: 'integer', description: 'Versión actual del convenio'),
        new OA\Property(property: 'conflict_id', type: 'integer'),
        new OA\Property(property: 'conflict_status', type: 'string', enum: ['pending', 'applied', 'kept_current']),
    ]
)]
class AgreementMutationController extends Controller
{
    public function __construct(private AgreementMutator $mutator) {}

    #[OA\Patch(
        path: '/v1/agreements/{agreement}', tags: ['Convenios'], summary: 'Editar un borrador con control de versión e idempotencia',
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(allOf: [
            new OA\Schema(ref: '#/components/schemas/MutationEnvelope'),
            new OA\Schema(properties: [new OA\Property(property: 'title', type: 'string'), new OA\Property(property: 'object', type: 'string', nullable: true), new OA\Property(property: 'scope', type: 'string', nullable: true)]),
        ])),
        responses: [new OA\Response(response: 200, description: 'Cambio confirmado o recibo del reintento', content: new OA\JsonContent(ref: '#/components/schemas/MutationResult')), new OA\Response(response: 409, description: 'Versión obsoleta u operation_id reutilizada con otro contenido'), new OA\Response(response: 422, description: 'Datos inválidos')]
    )]
    public function update(UpdateAgreementRequest $request, int $agreement): JsonResponse
    {
        return $this->execute($request, $agreement, 'update', $request->validated());
    }

    #[OA\Patch(
        path: '/v1/agreements/{agreement}/status', tags: ['Convenios'], summary: 'Cambiar estado con fundamento e historial atómico',
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(allOf: [new OA\Schema(ref: '#/components/schemas/MutationEnvelope'), new OA\Schema(required: ['status', 'reason'], properties: [new OA\Property(property: 'status', type: 'string', enum: ['draft', 'review', 'approved', 'signed', 'completed', 'abandoned', 'rescinded', 'archived']), new OA\Property(property: 'reason', type: 'string'), new OA\Property(property: 'signed_at', type: 'string', format: 'date'), new OA\Property(property: 'effective_at', type: 'string', format: 'date', description: 'Obligatoria al finalizar o registrar abandono; confirmación administrativa.')])])),
        responses: [new OA\Response(response: 200, description: 'Transición confirmada', content: new OA\JsonContent(ref: '#/components/schemas/MutationResult')), new OA\Response(response: 409, description: 'Conflicto'), new OA\Response(response: 422, description: 'Transición o invariantes inválidas')]
    )]
    public function updateStatus(Request $request, int $agreement): JsonResponse
    {
        $data = $request->validate([
            ...$this->envelope(), 'status' => ['required', Rule::enum(AgreementStatus::class)],
            'reason' => ['required', 'string', 'max:10000'],
            'signed_at' => ['sometimes', 'required', 'date', 'prohibited_unless:status,signed'],
            'effective_at' => ['required_if:status,completed,abandoned', 'date_format:Y-m-d', 'prohibited_unless:status,completed,abandoned'],
        ]);

        return $this->execute($request, $agreement, 'status', $data);
    }

    #[OA\Post(
        path: '/v1/agreements/{agreement}/people', tags: ['Convenios'], summary: 'Agregar participación; permite repetir persona con distinta operation_id',
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(allOf: [new OA\Schema(ref: '#/components/schemas/MutationEnvelope'), new OA\Schema(required: ['person_id', 'role'], properties: [new OA\Property(property: 'person_id', type: 'integer'), new OA\Property(property: 'role', type: 'string'), new OA\Property(property: 'start_date', type: 'string', format: 'date', nullable: true), new OA\Property(property: 'end_date', type: 'string', format: 'date', nullable: true)])])),
        responses: [new OA\Response(response: 200, description: 'Participación creada o recibo original', content: new OA\JsonContent(ref: '#/components/schemas/MutationResult')), new OA\Response(response: 409, description: 'Conflicto'), new OA\Response(response: 422, description: 'Datos inválidos')]
    )]
    public function storeParticipation(Request $request, int $agreement): JsonResponse
    {
        $data = $request->validate([
            ...$this->envelope(), 'person_id' => ['required_without:person', 'prohibits:person', 'integer', 'exists:people,id'],
            'person' => ['required_without:person_id', 'array:first_name,last_name'],
            'person.first_name' => ['required_with:person', 'string', 'max:255'],
            'person.last_name' => ['required_with:person', 'string', 'max:255'],
            'role' => ['required', 'string', 'max:50'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'career' => ['nullable', 'string', 'max:255'],
            'academic_tutor' => ['nullable', 'string', 'max:255'],
            'company_tutor' => ['nullable', 'string', 'max:255'],
            'weekly_hours' => ['nullable', 'integer', 'min:0', 'max:168'],
            'stipend' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'insurance' => ['nullable', 'string', 'max:255'],
            'tasks' => ['nullable', 'string'],
        ]);

        return $this->execute($request, $agreement, 'participation', $data);
    }

    #[OA\Post(
        path: '/v1/agreements/{agreement}/links', tags: ['Convenios'], summary: 'Agregar el único antecedente opcional del convenio',
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(allOf: [new OA\Schema(ref: '#/components/schemas/MutationEnvelope'), new OA\Schema(required: ['linked_agreement_id', 'link_type'], properties: [new OA\Property(property: 'linked_agreement_id', type: 'integer'), new OA\Property(property: 'link_type', type: 'string', enum: ['especifico_de', 'adenda_de', 'renovacion_de', 'sustituye_a'])])])),
        responses: [new OA\Response(response: 200, description: 'Vínculo confirmado', content: new OA\JsonContent(ref: '#/components/schemas/MutationResult')), new OA\Response(response: 409, description: 'Conflicto'), new OA\Response(response: 422, description: 'Vínculo incompatible, duplicado o circular')]
    )]
    public function storeLink(Request $request, int $agreement): JsonResponse
    {
        $data = $request->validate([
            ...$this->envelope(), 'linked_agreement_id' => ['required', 'integer'],
            'link_type' => ['required', Rule::enum(LinkType::class)->except([LinkType::RelacionadoCon])],
        ]);

        return $this->execute($request, $agreement, 'link', $data);
    }

    #[OA\Get(
        path: '/v1/agreements/{agreement}/links', tags: ['Convenios'], summary: 'Consultar el antecedente autorizado del convenio',
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'agreement', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Vínculos paginados'), new OA\Response(response: 404, description: 'Convenio inexistente o fuera del alcance')]
    )]
    public function links(Request $request, int $agreement): JsonResponse
    {
        $source = Agreement::query()->forUser($request->user())->findOrFail($agreement);
        $this->authorize('view', $source);
        $visible = Agreement::query()->forUser($request->user())->select('id');
        $links = AgreementLink::query()
            ->whereIn('agreement_id', clone $visible)->whereIn('linked_agreement_id', clone $visible)
            ->where('agreement_id', $agreement)
            ->where('link_type', '<>', LinkType::RelacionadoCon->value)
            ->orderBy('id')->paginate(25);

        return response()->json($links);
    }

    /** @param array<string, mixed> $data */
    private function execute(Request $request, int $agreement, string $action, array $data): JsonResponse
    {
        $version = (int) $data['version'];
        $operationId = $data['operation_id'];
        unset($data['version'], $data['operation_id']);

        $result = $this->mutator->execute($request->user(), $agreement, $version, $operationId, $action, $data);

        return response()->json($result, $result['http_status'] ?? 200);
    }

    /** @return array<string, list<string>> */
    private function envelope(): array
    {
        return ['version' => ['required', 'integer', 'min:1'], 'operation_id' => ['required', 'uuid']];
    }
}

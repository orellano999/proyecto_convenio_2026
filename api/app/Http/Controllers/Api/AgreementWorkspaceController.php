<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agreement;
use App\Models\AgreementType;
use App\Models\Person;
use App\Models\Unit;
use App\Services\AgreementMutator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class AgreementWorkspaceController extends Controller
{
    public function workflow(Request $request, int $agreement): JsonResponse
    {
        $model = Agreement::forUser($request->user())->findOrFail($agreement);
        $this->authorize('view', $model);
        $visible = Agreement::forUser($request->user())->select('id');

        return response()->json([
            'parties' => $model->parties()->with('representatives.person:id,first_name,last_name')->orderBy('id')->get(),
            'links' => $model->links()->where('link_type', '<>', 'relacionado_con')->whereIn('linked_agreement_id', $visible)->get()->map(function ($link): array {
                $target = Agreement::findOrFail($link->linked_agreement_id);

                return ['id' => $link->id, 'link_type' => $link->link_type->value, 'code' => $target->code, 'title' => $target->title];
            }),
            'transitions' => $model->transitions()->get(['id', 'from_status', 'to_status', 'reason', 'effective_at', 'created_at']),
        ]);
    }

    public function storeParty(Request $request, int $agreement, AgreementMutator $mutator): JsonResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'operation_id' => ['required', 'uuid'],
            'institution_name' => ['required', 'string', 'max:255'], 'is_unlpam' => ['required', 'boolean'],
            'cuit' => ['nullable', 'string', 'max:20'], 'address' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'], 'contact_phone' => ['nullable', 'string', 'max:30'],
        ]);
        $payload = $data;
        unset($payload['version'], $payload['operation_id']);

        return response()->json($mutator->execute($request->user(), $agreement, $data['version'], $data['operation_id'], 'party', $payload));
    }

    public function storeRepresentative(Request $request, int $agreement, AgreementMutator $mutator): JsonResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'operation_id' => ['required', 'uuid'],
            'party_id' => ['required', 'integer'], 'role_title' => ['required', 'string', 'max:255'],
            'person_id' => ['required_without:person', 'prohibits:person', 'integer', 'exists:people,id'],
            'person' => ['required_without:person_id', 'array:first_name,last_name'],
            'person.first_name' => ['required_with:person', 'string', 'max:255'], 'person.last_name' => ['required_with:person', 'string', 'max:255'],
        ]);
        $payload = $data;
        unset($payload['version'], $payload['operation_id']);

        return response()->json($mutator->execute($request->user(), $agreement, $data['version'], $data['operation_id'], 'representative', $payload));
    }

    #[OA\Get(path: '/v1/catalogs', operationId: 'getAgreementCatalogs', tags: ['Convenios'],
        summary: 'Consultar tipos de instrumento y unidades activas dentro del alcance del usuario',
        security: [['bearerAuth' => []]], responses: [
            new OA\Response(response: 200, description: 'Listas units y types con id y name'),
            new OA\Response(response: 401, description: 'No autenticado'),
        ])]
    public function catalogs(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Agreement::class);

        return response()->json([
            'units' => Unit::where('active', true)->when(! $request->user()->hasGlobalAccess(), fn ($query) => $query->whereKey($request->user()->unit_id))->orderBy('name')->get(['id', 'name']),
            'types' => AgreementType::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function people(Request $request, int $agreement): JsonResponse
    {
        $model = Agreement::forUser($request->user())->findOrFail($agreement);
        $this->authorize('view', $model);

        return response()->json($model->people()->with('person:id,first_name,last_name')->orderBy('id')->paginate(25));
    }

    public function candidates(Request $request, int $agreement): JsonResponse
    {
        $model = Agreement::forUser($request->user())->findOrFail($agreement);
        $this->authorize('update', $model);
        $visible = Agreement::forUser($request->user())->select('id');

        return response()->json(Person::query()->when(! $request->user()->isAdmin(), fn ($query) => $query->where(fn ($scope) => $scope->whereHas('agreementParticipations', fn ($participations) => $participations->whereIn('agreement_id', clone $visible))->orWhereHas('representations.party', fn ($parties) => $parties->whereIn('agreement_id', clone $visible))))
            ->orderBy('last_name')->orderBy('id')->paginate(25, ['id', 'first_name', 'last_name']));
    }

    public function observations(Request $request, int $agreement): JsonResponse
    {
        $model = Agreement::forUser($request->user())->findOrFail($agreement);
        $this->authorize('view', $model);

        return response()->json($model->observations()->with('author:id,name', 'resolver:id,name')->orderByDesc('id')->paginate(25));
    }

    public function storeObservation(Request $request, int $agreement, AgreementMutator $mutator): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'], 'operation_id' => ['required', 'uuid'], 'content' => ['required', 'string', 'max:10000']]);
        $result = $mutator->execute($request->user(), $agreement, $data['version'], $data['operation_id'], 'observation', ['content' => $data['content']]);

        return response()->json($result, $result['http_status'] ?? 200);
    }

    public function resolveObservation(Request $request, int $agreement, int $observation, AgreementMutator $mutator): JsonResponse
    {
        $data = $request->validate(['version' => ['required', 'integer', 'min:1'], 'operation_id' => ['required', 'uuid'], 'resolution_response' => ['required', 'string', 'max:10000']]);
        $result = $mutator->execute($request->user(), $agreement, $data['version'], $data['operation_id'], 'observation_resolve', ['observation_id' => $observation, 'resolution_response' => $data['resolution_response']]);

        return response()->json($result);
    }
}

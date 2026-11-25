<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;

class UserController extends Controller
{
    #[OA\Post(
        path: '/v1/users', tags: ['Usuarios'], summary: 'Crear una cuenta (solo administración)',
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['name', 'email', 'password', 'password_confirmation', 'role', 'unit_id'],
            properties: [
                new OA\Property(property: 'name', type: 'string'),
                new OA\Property(property: 'email', type: 'string', format: 'email'),
                new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8),
                new OA\Property(property: 'password_confirmation', type: 'string', format: 'password'),
                new OA\Property(property: 'role', type: 'string', enum: ['gestor', 'revisor', 'consulta']),
                new OA\Property(property: 'unit_id', type: 'integer', nullable: true, description: 'Unidad activa; null para revisión global.'),
            ],
        )),
        responses: [
            new OA\Response(response: 201, description: 'Cuenta activa creada'),
            new OA\Response(response: 401, description: 'Sin sesión válida'),
            new OA\Response(response: 403, description: 'Requiere administración'),
            new OA\Response(response: 422, description: 'Datos de alta inválidos'),
        ],
    )]
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
            'role' => ['required', Rule::in([Role::Gestor->value, Role::Revisor->value, Role::Consulta->value])],
            'unit_id' => ['present', 'required_unless:role,revisor', 'nullable', 'integer', Rule::exists('units', 'id')->where('active', true)],
        ], [
            'email.unique' => 'Ya existe una cuenta con ese correo.',
            'password.confirmed' => 'Las contraseñas deben coincidir.',
            'password.regex' => 'La contraseña admite hasta 72 bytes y no puede contener caracteres nulos.',
            'unit_id.required_unless' => 'Seleccioná una unidad para este rol.',
        ]);

        $data['password'] = Hash::make($data['password']);
        $user = DB::transaction(function () use ($data, $request): User {
            $user = User::create([...$data, 'active' => true]);
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'create',
                'model_type' => User::class,
                'model_id' => $user->id,
                'new_values' => $user->only(['role', 'unit_id', 'active']),
            ]);

            return $user;
        });

        return (new UserResource($user->load('unit')))->response()->setStatusCode(201);
    }

    #[OA\Get(
        path: '/v1/users', tags: ['Usuarios'], summary: 'Consultar usuarios, roles y unidades (solo administración)',
        description: 'Listado de solo lectura, ordenado por identificador, con 25 usuarios por página. No expone contraseñas ni tokens.',
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'role', in: 'query', schema: new OA\Schema(type: 'string', enum: ['admin', 'gestor', 'revisor', 'consulta'])),
            new OA\Parameter(name: 'unit_id', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'active', in: 'query', description: '1 para activos, 0 para inactivos', schema: new OA\Schema(type: 'integer', enum: [0, 1])),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'data: usuarios con id, name, email, role, active, has_global_scope y unit (id, name, code o null); links y meta de paginación.'),
            new OA\Response(response: 401, description: 'Sin autenticación válida o cuenta desactivada'),
            new OA\Response(response: 403, description: 'Requiere administración'),
            new OA\Response(response: 422, description: 'Filtros inválidos; errors contiene los errores por campo'),
        ]
    )]
    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->isAdmin(), 403);
        $filters = $request->validate([
            'role' => ['sometimes', 'required', Rule::enum(Role::class)],
            'unit_id' => ['sometimes', 'required', 'integer', 'min:1', 'exists:units,id'],
            'active' => ['sometimes', 'required', 'boolean'],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
        ]);

        $users = User::query()->select(['id', 'name', 'email', 'role', 'active', 'unit_id'])->with('unit:id,name,code');
        foreach (['role', 'unit_id', 'active'] as $field) {
            if (array_key_exists($field, $filters)) {
                $users->where($field, $filters[$field]);
            }
        }

        return UserResource::collection($users->orderBy('id')->paginate(25)->withQueryString());
    }
}

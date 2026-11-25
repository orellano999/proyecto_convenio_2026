<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use OpenApi\Attributes as OA;

class AuthController extends Controller
{
    #[OA\Post(
        path: '/v1/auth/login',
        operationId: 'authLogin',
        summary: 'Iniciar sesión y obtener token Sanctum',
        description: 'Valida las credenciales del usuario y retorna un token de acceso Bearer junto a los datos del perfil y rol.',
        tags: ['Autenticación'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Credenciales de acceso',
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'admin@unlpam.edu.ar'),
                    new OA\Property(property: 'password', type: 'string', format: 'password', example: 'Password123!'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Autenticación exitosa',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'token', type: 'string', example: '1|2abcDefGhi...'),
                        new OA\Property(property: 'expires_at', type: 'string', format: 'date-time', description: 'Vencimiento absoluto del token, ocho horas desde su emisión.'),
                        new OA\Property(
                            property: 'user',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'id', type: 'integer', example: 1),
                                new OA\Property(property: 'name', type: 'string', example: 'Administrador General'),
                                new OA\Property(property: 'email', type: 'string', example: 'admin@unlpam.edu.ar'),
                                new OA\Property(property: 'role', type: 'string', example: 'admin'),
                                new OA\Property(property: 'unit_id', type: 'integer', nullable: true, example: null),
                            ]
                        ),
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'Credenciales inválidas o cuenta deshabilitada',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Credenciales incorrectas o usuario inactivo.'),
                    ]
                )
            ),
            new OA\Response(
                response: 422,
                description: 'Error de validación de formulario'
            ),
        ]
    )]
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password) || ! $user->active) {
            return response()->json([
                'message' => 'Credenciales incorrectas o usuario inactivo.',
            ], 401);
        }

        return DB::transaction(function () use ($user): JsonResponse {
            $verifiedHash = $user->getAuthPassword();
            $user = User::find($user->id);
            if (! $user || ! $user->active || ! hash_equals($verifiedHash, $user->getAuthPassword())) {
                return response()->json(['message' => 'Credenciales incorrectas o usuario inactivo.'], 401);
            }

            $expiresAt = now()->addMinutes(config('sanctum.expiration'))->startOfSecond();
            $token = $user->createToken('unlpam-convenios-api', ['*'], $expiresAt)->plainTextToken;

            return response()->json([
                'token' => $token,
                'expires_at' => $expiresAt->toIso8601String(),
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'unit_id' => $user->unit_id,
                    'unit' => $user->unit ? [
                        'id' => $user->unit->id,
                        'name' => $user->unit->name,
                        'code' => $user->unit->code,
                    ] : null,
                ],
            ]);
        });
    }

    #[OA\Get(
        path: '/v1/auth/me',
        operationId: 'authMe',
        summary: 'Obtener datos del usuario autenticado',
        description: 'Retorna el perfil del usuario, su rol y la unidad académica a la que pertenece.',
        security: [['bearerAuth' => []]],
        tags: ['Autenticación'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Perfil obtenido exitosamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'id', type: 'integer', example: 1),
                        new OA\Property(property: 'name', type: 'string', example: 'Administrador'),
                        new OA\Property(property: 'email', type: 'string', example: 'admin@unlpam.edu.ar'),
                        new OA\Property(property: 'role', type: 'string', example: 'admin'),
                        new OA\Property(property: 'unit_id', type: 'integer', nullable: true, example: null),
                        new OA\Property(property: 'has_global_scope', type: 'boolean', example: true),
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'No autenticado'
            ),
        ]
    )]
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('unit');

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'unit_id' => $user->unit_id,
            'unit' => $user->unit ? [
                'id' => $user->unit->id,
                'name' => $user->unit->name,
                'code' => $user->unit->code,
            ] : null,
            'has_global_scope' => $user->hasGlobalAccess(),
        ]);
    }

    #[OA\Post(
        path: '/v1/auth/logout',
        operationId: 'authLogout',
        summary: 'Cerrar sesión actual',
        description: 'Revoca el token actual de Sanctum del usuario autenticado.',
        security: [['bearerAuth' => []]],
        tags: ['Autenticación'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Sesión cerrada correctamente',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'message', type: 'string', example: 'Sesión cerrada correctamente.'),
                    ]
                )
            ),
            new OA\Response(
                response: 401,
                description: 'No autenticado'
            ),
        ]
    )]
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Sesión cerrada correctamente.',
        ]);
    }
}

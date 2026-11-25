<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (!$user) {
            return response()->json(['message' => 'No autenticado.'], 401);
        }

        // Si es Admin, tiene acceso total siempre
        if ($user->isAdmin()) {
            return $next($request);
        }

        $userRole = $user->role instanceof Role ? $user->role->value : (string) $user->role;

        if (!in_array($userRole, $roles, true)) {
            return response()->json([
                'message' => 'No posee los permisos necesarios para realizar esta acción.',
                'required_roles' => $roles,
            ], 403);
        }

        return $next($request);
    }
}

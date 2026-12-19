<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Corta la sesión al instante si el usuario fue desactivado o si su token es anterior
 * a un reseteo / cambio de clave. Mientras deba cambiar su clave solo puede usar /auth/*.
 */
class SesionVigente
{
    public function handle(Request $request, Closure $next)
    {
        $user = auth('api')->user();
        if (! $user || ! $user->activo) {
            return response()->json(['message' => 'Sesión no válida'], 401);
        }
        if (auth('api')->getToken() && (int) auth('api')->payload()->get('tv') !== (int) $user->token_version) {
            return response()->json(['message' => 'Sesión expirada. Vuelva a iniciar sesión'], 401);
        }
        if ($user->debe_cambiar_password && ! $request->is('api/auth/*')) {
            return response()->json(['message' => 'Debe cambiar su contraseña', 'codigo' => 'cambiar_password'], 403);
        }

        return $next($request);
    }
}

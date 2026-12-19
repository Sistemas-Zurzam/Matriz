<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\User;
use App\Registros\Permisos;
use App\Registros\Recursos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    private const MAX_INTENTOS = 5;
    private const BLOQUEO_MIN = 15;

    public function login(Request $request): JsonResponse
    {
        $c = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $u = User::where('email', $c['email'])->first();
        $mensaje = ['message' => 'Credenciales inválidas o cuenta bloqueada temporalmente'];

        if ($u && $u->bloqueado_hasta?->isFuture()) {
            Auditoria::registrar('login_bloqueado', detalle: ['email' => $c['email']], userId: $u->id);

            return response()->json($mensaje, 401);
        }

        if (! $u || ! $u->activo || ! Hash::check($c['password'], $u->password)) {
            if ($u) {
                $u->intentos_fallidos++;
                if ($u->intentos_fallidos >= self::MAX_INTENTOS) {
                    $u->bloqueado_hasta = now()->addMinutes(self::BLOQUEO_MIN);
                    $u->intentos_fallidos = 0;
                    Auditoria::registrar('cuenta_bloqueada', detalle: ['minutos' => self::BLOQUEO_MIN], userId: $u->id);
                }
                $u->save();
            }
            Auditoria::registrar('login_fallido', detalle: ['email' => $c['email']], userId: $u?->id);

            return response()->json($mensaje, 401);
        }

        $u->forceFill(['intentos_fallidos' => 0, 'bloqueado_hasta' => null])->save();
        $token = auth('api')->login($u);
        Auditoria::registrar('login', userId: $u->id);

        return $this->conToken($token);
    }

    public function me(): JsonResponse
    {
        return response()->json($this->perfil(auth('api')->user()));
    }

    public function refresh(): JsonResponse
    {
        return $this->conToken(auth('api')->refresh());
    }

    public function logout(): JsonResponse
    {
        Auditoria::registrar('logout');
        auth('api')->logout();

        return response()->json(['message' => 'Sesión cerrada']);
    }

    public function cambiarPassword(Request $request): JsonResponse
    {
        $d = $request->validate([
            'actual' => ['required', 'string'],
            'nueva' => ['required', 'confirmed', 'different:actual', Password::min(10)->letters()->numbers()],
        ]);
        $u = auth('api')->user();
        abort_unless(Hash::check($d['actual'], $u->password), 422, 'La contraseña actual no es correcta');

        $u->forceFill(['password' => $d['nueva'], 'debe_cambiar_password' => false, 'token_version' => $u->token_version + 1])->save();
        Auditoria::registrar('cambio_password');
        auth('api')->logout();   // el token anterior queda invalidado

        return $this->conToken(auth('api')->login($u->fresh()));
    }

    private function perfil(User $u): array
    {
        return [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'role_nombre' => \App\Models\Rol::where('clave', $u->role)->value('nombre') ?? $u->role,
            'debe_cambiar_password' => $u->debe_cambiar_password,
            'menu' => $u->debe_cambiar_password ? [] : Permisos::menu($u),
            // recurso => acciones permitidas (ver, crear, editar, eliminar, validar, exportar); la pantalla lo usa para mostrar u ocultar botones
            'permisos' => $u->debe_cambiar_password ? (object) [] : (object) collect(Recursos::recursos())->map(fn ($d, $n) => Permisos::acciones($u, $n))->filter()->all(),
        ];
    }

    private function conToken(string $token): JsonResponse
    {
        return response()->json([
            'access_token' => $token, 'token_type' => 'bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60,
            'user' => $this->perfil(auth('api')->user()),
        ]);
    }
}

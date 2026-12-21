<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Administración de usuarios. Solo Gerencia (ver rutas). */
class UsuarioController extends Controller
{
    private const CAMPOS = ['id', 'name', 'email', 'role', 'activo', 'debe_cambiar_password', 'bloqueado_hasta', 'created_at'];

    /** Filtros: buscar (nombre o correo), rol, estado (activos|inactivos) y empresa (quien la tiene asignada o no tiene límite). */
    public function index(Request $r): JsonResponse
    {
        $r->validate(['estado' => ['nullable', 'in:activos,inactivos'], 'empresa' => ['nullable', 'integer'], 'rol' => ['nullable', 'string', 'max:40']]);
        $pagina = User::with('empresasAsignadas:empresas.id,empresas.razon_social')
            ->addSelect(['ultimo_ingreso' => Auditoria::select('created_at')->whereColumn('user_id', 'users.id')->where('accion', 'login')->latest('created_at')->limit(1)])
            ->when($r->query('buscar'), fn ($q, $t) => $q->where(fn ($w) => $w->where('name', 'like', "%$t%")->orWhere('email', 'like', "%$t%")))
            ->when($r->query('rol'), fn ($q, $rol) => $q->where('role', $rol))
            ->when($r->query('estado'), fn ($q, $e) => $q->where('activo', $e === 'activos'))
            ->when($r->query('empresa'), fn ($q, $emp) => $q->where(fn ($w) => $w->whereHas('empresasAsignadas', fn ($x) => $x->where('empresas.id', $emp))->orWhereDoesntHave('empresasAsignadas')))
            ->orderBy('name')->paginate(min((int) $r->query('por_pagina', 15), 200));
        $pagina->getCollection()->transform(fn (User $u) => $u->only(self::CAMPOS) + [
            'ultimo_ingreso' => $u->ultimo_ingreso,
            'empresas' => $u->empresasAsignadas->pluck('id')->all(),
            'empresas_nombres' => $u->empresasAsignadas->pluck('razon_social')->all(),
        ]);

        return response()->json($pagina->toArray() + ['resumen' => ['total' => User::count(), 'activos' => User::where('activo', true)->count()]]);
    }

    /** Empresas a las que se limita un usuario. Lista vacía = ve todas. Gerencia nunca se limita. */
    public function empresas(Request $r, User $usuario): JsonResponse
    {
        abort_if($usuario->role === 'gerencia', 422, 'Gerencia ve todas las empresas; no se le asignan empresas.');
        $d = $r->validate(['empresas' => ['present', 'array', 'max:500'], 'empresas.*' => ['integer', 'distinct', 'exists:empresas,id']]);
        $antes = $usuario->empresasAsignadas()->pluck('empresas.id')->all();
        $usuario->empresasAsignadas()->sync($d['empresas']);
        Auditoria::registrar('usuario_editado', 'usuarios', $usuario->id, ['empresas_antes' => $antes, 'empresas_despues' => $d['empresas']]);

        return response()->json(['empresas' => $d['empresas']]);
    }

    public function store(Request $r): JsonResponse
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::exists('roles', 'clave')],
        ]);
        $temp = $this->clave();
        $u = new User($d + ['password' => $temp]);
        $u->forceFill(['debe_cambiar_password' => true])->save();
        Auditoria::registrar('usuario_creado', 'usuarios', $u->id, ['email' => $u->email, 'role' => $u->role]);

        return response()->json($u->only(self::CAMPOS) + ['password_temporal' => $temp], 201);
    }

    public function update(Request $r, User $usuario): JsonResponse
    {
        $d = $r->validate(['name' => ['sometimes', 'string', 'max:255'], 'role' => ['sometimes', Rule::exists('roles', 'clave')]]);
        if (($d['role'] ?? null) === 'gerencia') {
            $usuario->empresasAsignadas()->detach();   // Gerencia ve todo
        }
        if (isset($d['role']) && $d['role'] !== $usuario->role) {
            $this->protegerGerencia($r, $usuario, 'cambiar el rol de');
            $usuario->token_version++;   // el rol nuevo rige de inmediato
        }
        $antes = $usuario->only(array_keys($d));
        $usuario->fill($d)->save();
        Auditoria::registrar('usuario_editado', 'usuarios', $usuario->id, ['antes' => $antes, 'despues' => $d]);

        return response()->json($usuario->only(self::CAMPOS));
    }

    public function desactivar(Request $r, User $usuario): JsonResponse
    {
        $this->protegerGerencia($r, $usuario, 'desactivar a');
        $usuario->forceFill(['activo' => false, 'token_version' => $usuario->token_version + 1])->save();
        Auditoria::registrar('usuario_desactivado', 'usuarios', $usuario->id);

        return response()->json($usuario->only(self::CAMPOS));
    }

    public function activar(User $usuario): JsonResponse
    {
        $usuario->forceFill(['activo' => true, 'intentos_fallidos' => 0, 'bloqueado_hasta' => null])->save();
        Auditoria::registrar('usuario_activado', 'usuarios', $usuario->id);

        return response()->json($usuario->only(self::CAMPOS));
    }

    public function resetPassword(User $usuario): JsonResponse
    {
        $temp = $this->clave();
        $usuario->forceFill([
            'password' => $temp, 'debe_cambiar_password' => true, 'token_version' => $usuario->token_version + 1,
            'intentos_fallidos' => 0, 'bloqueado_hasta' => null,
        ])->save();
        Auditoria::registrar('password_reseteada', 'usuarios', $usuario->id);

        return response()->json(['password_temporal' => $temp]);
    }

    /** No auto-desactivarse ni dejar el sistema sin ningún gerente activo. */
    private function protegerGerencia(Request $r, User $u, string $verbo): void
    {
        abort_if($r->user()->is($u), 422, "No puede $verbo su propia cuenta");
        if ($u->role === 'gerencia' && $u->activo) {
            abort_if(User::where('role', 'gerencia')->where('activo', true)->count() <= 1, 422, 'Debe quedar al menos un gerente activo');
        }
    }

    private function clave(): string
    {
        return Str::password(14, symbols: false);
    }
}

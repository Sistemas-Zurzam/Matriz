<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Rol;
use App\Models\User;
use App\Registros\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Perfiles de usuario y sus permisos por módulo. Solo Gerencia los administra; el perfil «gerencia» no se edita. */
class RolController extends Controller
{
    public function index(): JsonResponse
    {
        $usuarios = User::selectRaw('role, count(*) as n')->groupBy('role')->pluck('n', 'role');
        $roles = Rol::with('permisos')->orderByDesc('sistema')->orderBy('nombre')->get()->map(fn (Rol $r) => [
            'id' => $r->id, 'clave' => $r->clave, 'nombre' => $r->nombre, 'descripcion' => $r->descripcion, 'sistema' => $r->sistema,
            'usuarios' => (int) ($usuarios[$r->clave] ?? 0),
            'permisos' => $r->sistema ? (object) [] : (object) $r->mapaPermisos(),
        ]);

        return response()->json([
            'roles' => $roles,
            'modulos' => array_values(Permisos::modulos()),
            'acciones' => collect(Permisos::ACCIONES)->map(fn ($t, $k) => ['clave' => $k, 'titulo' => $t])->values(),
        ]);
    }

    public function store(Request $r): JsonResponse
    {
        $d = $this->validar($r);
        $clave = $this->claveLibre($d['nombre']);
        $rol = DB::transaction(function () use ($d, $clave) {
            $rol = new Rol(['nombre' => $d['nombre'], 'descripcion' => $d['descripcion'] ?? null]);
            $rol->forceFill(['clave' => $clave])->save();
            $this->guardarPermisos($rol, $d['permisos'] ?? []);

            return $rol;
        });
        Auditoria::registrar('rol_creado', 'roles', $rol->id, ['nombre' => $rol->nombre, 'permisos' => $rol->fresh('permisos')->mapaPermisos()]);

        return response()->json($rol->fresh('permisos'), 201);
    }

    public function update(Request $r, Rol $rol): JsonResponse
    {
        abort_if($rol->sistema, 422, 'El perfil de Gerencia tiene acceso total y no se modifica.');
        $d = $this->validar($r, $rol);
        $antes = $rol->mapaPermisos();
        DB::transaction(function () use ($rol, $d) {
            $rol->update(['nombre' => $d['nombre'], 'descripcion' => $d['descripcion'] ?? null]);
            $this->guardarPermisos($rol, $d['permisos'] ?? []);
        });
        $rol->load('permisos');
        Auditoria::registrar('rol_editado', 'roles', $rol->id, ['nombre' => $rol->nombre, 'antes' => $antes, 'despues' => $rol->mapaPermisos()]);

        return response()->json($rol);
    }

    public function destroy(Rol $rol): JsonResponse
    {
        abort_if($rol->sistema, 422, 'El perfil de Gerencia no se elimina.');
        $n = User::where('role', $rol->clave)->count();
        abort_if($n > 0, 409, "Hay {$n} usuario(s) con este perfil. Cámbieles el perfil antes de eliminarlo.");
        $rol->delete();
        Auditoria::registrar('rol_eliminado', 'roles', $rol->id, ['nombre' => $rol->nombre]);

        return response()->json(['message' => 'Perfil eliminado']);
    }

    private function validar(Request $r, ?Rol $actual = null): array
    {
        return $r->validate([
            'nombre' => ['required', 'string', 'min:3', 'max:80', \Illuminate\Validation\Rule::unique('roles', 'nombre')->ignore($actual?->id)],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'permisos' => ['nullable', 'array'],
            'permisos.*' => ['array'],
            'permisos.*.*' => ['string'],
        ], ['nombre.unique' => 'Ya existe un perfil con ese nombre.']);
    }

    private function claveLibre(string $nombre): string
    {
        $base = Str::slug($nombre, '_') ?: 'perfil';
        $clave = $base;
        for ($i = 2; Rol::where('clave', $clave)->exists(); $i++) {
            $clave = $base.'_'.$i;
        }

        return $clave;
    }

    private function guardarPermisos(Rol $rol, array $pedidos): void
    {
        $rol->permisos()->delete();
        foreach (Permisos::normalizar($pedidos) as $modulo => $acciones) {
            foreach ($acciones as $a) {
                $rol->permisos()->create(['modulo' => $modulo, 'accion' => $a]);
            }
        }
    }
}

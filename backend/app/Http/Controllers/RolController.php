<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Rol;
use App\Models\RolPermiso;
use App\Models\User;
use App\Registros\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Perfiles de usuario y sus permisos por módulo. Solo Gerencia los administra; el perfil «gerencia» no se edita. */
class RolController extends Controller
{
    public function index(): JsonResponse
    {
        $usuarios = User::selectRaw('role, count(*) as n')->groupBy('role')->pluck('n', 'role');
        $roles = Rol::with('permisos')->orderByDesc('sistema')->orderBy('nombre')->get()->map(fn (Rol $r) => [
            'id' => $r->id, 'clave' => $r->clave, 'nombre' => $r->nombre, 'descripcion' => $r->descripcion, 'sistema' => $r->sistema,
            'usuarios' => (int) ($usuarios[$r->clave] ?? 0),
            'consulta_tesoreria' => ! $r->sistema && $this->tieneConsultaTesoreria($r->mapaPermisos()),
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

    /** Módulos de Tesorería que un perfil necesita ver para consultar el flujo de efectivo y los cruces (solo lectura). */
    public const CONSULTA_TESORERIA = ['flujos', 'bancos', 'deudas', 'cobros-pagos'];

    /**
     * Interruptor de «consulta de Tesorería»: da o quita solo el permiso de ver de esos módulos. Quitarlo no toca
     * módulos donde el perfil además registra o edita (eso se cambia desde la tabla de permisos).
     */
    public function consultaTesoreria(Request $r, Rol $rol): JsonResponse
    {
        abort_if($rol->sistema, 422, 'El perfil de Gerencia tiene acceso total y no se modifica.');
        $activo = $r->validate(['activo' => ['required', 'boolean']])['activo'];
        $antes = $rol->mapaPermisos();

        if (! $activo) {
            $registra = array_values(array_filter(self::CONSULTA_TESORERIA, fn ($m) => count($antes[$m] ?? []) > 1));
            abort_if($registra !== [], 422, 'Este perfil también registra o edita en: '.implode(', ', $registra).'. Quite esos permisos desde la tabla.');
        }

        DB::transaction(function () use ($rol, $activo) {
            foreach (self::CONSULTA_TESORERIA as $modulo) {
                if ($activo) {
                    RolPermiso::query()->insertOrIgnore(['rol_id' => $rol->id, 'modulo' => $modulo, 'accion' => 'ver']);
                } else {
                    RolPermiso::query()->where(['rol_id' => $rol->id, 'modulo' => $modulo, 'accion' => 'ver'])->delete();
                }
            }
        });
        $rol->load('permisos');
        Auditoria::registrar('rol_editado', 'roles', $rol->id, ['nombre' => $rol->nombre, 'consulta_tesoreria' => $activo, 'antes' => $antes, 'despues' => $rol->mapaPermisos()]);

        return response()->json(['consulta_tesoreria' => $activo]);
    }

    /** @param  array<string, string[]>  $permisos */
    private function tieneConsultaTesoreria(array $permisos): bool
    {
        foreach (self::CONSULTA_TESORERIA as $modulo) {
            if (! in_array('ver', $permisos[$modulo] ?? [], true)) {
                return false;
            }
        }

        return true;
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
            'nombre' => ['required', 'string', 'min:3', 'max:80', Rule::unique('roles', 'nombre')->ignore($actual?->id)],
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

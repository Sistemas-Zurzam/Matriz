<?php

namespace App\Registros;

use App\Models\Registro;
use App\Models\User;

/** Comprueba el permiso del perfil sobre un recurso y busca registros dentro del alcance de empresas del usuario. */
final class AccesoRecursos
{
    /** @param string $accion ver | crear | editar | eliminar | validar | exportar, o «escribir» (crear o editar) */
    public function recurso(User $u, string $nombre, string $accion): array
    {
        $def = Recursos::get($nombre) ?? abort(404, 'Recurso no existe');
        $ok = $accion === 'escribir' ? Permisos::puedeEscribir($u, $nombre) : Permisos::puede($u, $nombre, $accion);
        abort_unless($ok, 403, 'Su perfil no tiene permiso para esta acción');

        return $def;
    }

    /** Busca un registro dentro del alcance de empresas del usuario (404 si no le corresponde). */
    public function buscar(User $u, array $def, string $recurso, int $id): Registro
    {
        return Alcance::aplicar($def['modelo']::query(), $recurso, $u)->findOrFail($id);
    }

    public function exigirAlcance(User $u, array $datos): void
    {
        abort_unless(
            Alcance::permiteEmpresas($u, [$datos['empresa_id'] ?? null, $datos['empresa_origen_id'] ?? null, $datos['empresa_destino_id'] ?? null]),
            403, 'No puede registrar datos de una empresa que no tiene asignada',
        );
    }
}

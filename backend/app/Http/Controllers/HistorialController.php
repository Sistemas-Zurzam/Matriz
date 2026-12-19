<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Registros\AccesoRecursos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Historial de un registro: quién lo creó, editó, adjuntó, validó o reabrió, y qué cambió. */
class HistorialController extends Controller
{
    private const ACCIONES = ['crear', 'editar', 'validar', 'reabrir', 'adjuntar', 'quitar_archivo'];

    public function __invoke(Request $r, string $recurso, int $id, AccesoRecursos $acceso): JsonResponse
    {
        $def = $acceso->recurso($r->user(), $recurso, 'ver');
        $acceso->buscar($r->user(), $def, $recurso, $id);
        $eventos = Auditoria::with('user:id,name')->where('recurso', $recurso)->where('registro_id', $id)
            ->whereIn('accion', self::ACCIONES)->latest('id')->limit(100)->get(['id', 'user_id', 'accion', 'detalle', 'created_at']);

        return response()->json($eventos->map(fn ($e) => [
            'id' => $e->id, 'accion' => $e->accion, 'detalle' => $e->detalle, 'fecha' => $e->created_at, 'usuario' => $e->user?->name,
        ]));
    }
}

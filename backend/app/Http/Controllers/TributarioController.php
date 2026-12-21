<?php

namespace App\Http\Controllers;

use App\Registros\Alcance;
use App\Registros\Permisos;
use App\Tributario\ResumenTributario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Planeamiento tributario: resumen de la carga tributaria. El detalle es el registro «Obligaciones tributarias». */
class TributarioController extends Controller
{
    public function resumen(Request $r, ResumenTributario $resumen): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'tributos', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['anio' => ['nullable', 'integer', 'between:2000,2100'], 'empresa_id' => ['nullable', 'integer']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($resumen->generar($r->user(), (int) ($f['anio'] ?? now()->year), isset($f['empresa_id']) ? (int) $f['empresa_id'] : null));
    }
}

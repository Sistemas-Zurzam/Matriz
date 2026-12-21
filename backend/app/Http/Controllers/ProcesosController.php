<?php

namespace App\Http\Controllers;

use App\Procesos\MatrizRiesgos;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Procesos y riesgos: mapa de calor de la matriz de riesgos. El detalle son los registros «Matriz de riesgos» y «Catálogo de procesos». */
class ProcesosController extends Controller
{
    public function matriz(Request $r, MatrizRiesgos $matriz): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'riesgos', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['empresa_id' => ['nullable', 'integer']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($matriz->generar($r->user(), isset($f['empresa_id']) ? (int) $f['empresa_id'] : null));
    }
}

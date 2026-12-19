<?php

namespace App\Http\Controllers;

use App\Models\TransferenciaInterna;
use App\Registros\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Relaciones entre empresas del grupo, a partir de las transferencias internas registradas por Tesorería. */
class RelacionesController extends Controller
{
    public function __invoke(Request $r): JsonResponse
    {
        if (! Permisos::puede($r->user(), 'transferencias-internas', 'ver')) {
            return response()->json(['transferencias' => []]);
        }
        $filas = \App\Registros\Alcance::aplicar(TransferenciaInterna::query(), 'transferencias-internas', $r->user())->whereNotNull('empresa_origen_id')->whereNotNull('empresa_destino_id')
            ->selectRaw('empresa_origen_id as origen, empresa_destino_id as destino, sum(importe) as importe, count(*) as movimientos')
            ->groupBy('empresa_origen_id', 'empresa_destino_id')->get();

        return response()->json(['transferencias' => $filas->map(fn ($f) => ['origen' => (int) $f->origen, 'destino' => (int) $f->destino, 'importe' => round((float) $f->importe, 2), 'movimientos' => (int) $f->movimientos])->values()]);
    }
}

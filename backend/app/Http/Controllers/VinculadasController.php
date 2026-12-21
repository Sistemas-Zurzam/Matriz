<?php

namespace App\Http\Controllers;

use App\Models\CotizacionVinculada;
use App\Registros\Alcance;
use App\Registros\Permisos;
use App\Vinculadas\ResumenVinculadas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Operaciones vinculadas: resumen y hallazgos, y la cotización externa para comparar. El detalle es el registro «Operaciones vinculadas». */
class VinculadasController extends Controller
{
    public function resumen(Request $r, ResumenVinculadas $resumen): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'operaciones-vinculadas', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['anio' => ['nullable', 'integer', 'between:2000,2100'], 'mes' => ['nullable', 'regex:/^(0[1-9]|1[0-2])$/']]);

        return response()->json($resumen->generar($r->user(), (int) ($f['anio'] ?? now()->year), $f['mes'] ?? null));
    }

    /** Registra (o quita, si no trae monto) la cotización externa de un servicio interno. */
    public function cotizar(Request $r): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'operaciones-vinculadas', 'editar'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate([
            'empresa_origen_id' => ['required', 'integer', 'exists:empresas,id'], 'empresa_destino_id' => ['required', 'integer', 'exists:empresas,id'],
            'servicio' => ['required', 'string', 'max:255'], 'monto' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ]);
        abort_unless(Alcance::permiteEmpresas($r->user(), [$f['empresa_origen_id'], $f['empresa_destino_id']]), 403, 'No tiene asignada esa empresa');

        $clave = ['empresa_origen_id' => $f['empresa_origen_id'], 'empresa_destino_id' => $f['empresa_destino_id'], 'servicio' => $f['servicio']];
        if ($f['monto'] === null) {
            CotizacionVinculada::where($clave)->delete();
        } else {
            CotizacionVinculada::updateOrCreate($clave, ['monto' => $f['monto'], 'actualizado_por' => $r->user()->id]);
        }

        return response()->json(['ok' => true]);
    }
}

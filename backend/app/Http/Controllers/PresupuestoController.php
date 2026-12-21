<?php

namespace App\Http\Controllers;

use App\Presupuestos\EjecucionPresupuestal;
use App\Presupuestos\SimuladorFinanciero;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Presupuestos y simulación: presupuesto frente a ejecución y simulador de escenarios. El detalle es el registro «Presupuestos». */
class PresupuestoController extends Controller
{
    public function ejecucion(Request $r, EjecucionPresupuestal $ejecucion): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'presupuestos', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['anio' => ['nullable', 'integer', 'between:2000,2100'], 'empresa_id' => ['nullable', 'integer']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($ejecucion->generar($r->user(), (int) ($f['anio'] ?? now()->year), isset($f['empresa_id']) ? (int) $f['empresa_id'] : null));
    }

    public function simular(Request $r, SimuladorFinanciero $simulador): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'presupuestos', 'ver') && Permisos::puede($r->user(), 'contab-resultados', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate([
            'empresa_id' => ['nullable', 'integer'], 'periodo' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'ventas' => ['nullable', 'numeric', 'between:-100,500'], 'costos' => ['nullable', 'numeric', 'between:-100,500'], 'gastos' => ['nullable', 'numeric', 'between:-100,500'],
            'personas' => ['nullable', 'integer', 'min:0', 'max:10000'], 'regularizacion' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'prestamo' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'tasa_prestamo' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'maquinaria' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
        ]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($simulador->simular($r->user(), $f, isset($f['empresa_id']) ? (int) $f['empresa_id'] : null, $f['periodo'] ?? null));
    }
}

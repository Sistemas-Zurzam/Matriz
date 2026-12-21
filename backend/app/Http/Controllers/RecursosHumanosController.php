<?php

namespace App\Http\Controllers;

use App\RecursosHumanos\ResumenRecursosHumanos;
use App\Registros\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Recursos Humanos: resumen agregado de costos y obligaciones laborales. El detalle son los registros «Dotación» y «Obligaciones laborales». */
class RecursosHumanosController extends Controller
{
    public function resumen(Request $r, ResumenRecursosHumanos $resumen): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'dotacion', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['anio' => ['nullable', 'integer', 'between:2000,2100'], 'mes' => ['nullable', 'regex:/^(0[1-9]|1[0-2])$/']]);

        return response()->json($resumen->generar($r->user(), (int) ($f['anio'] ?? now()->year), $f['mes'] ?? null));
    }
}

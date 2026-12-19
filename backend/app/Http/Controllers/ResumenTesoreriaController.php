<?php

namespace App\Http\Controllers;

use App\Registros\Alcance;
use App\Registros\Permisos;
use App\Tesoreria\ResumenTesoreria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Resumen de Tesorería: cada bloque aparece solo si el perfil puede ver los datos que lo alimentan. */
class ResumenTesoreriaController extends Controller
{
    private const MODULOS = ['saldos-diarios', 'deudas', 'cobros-pagos', 'flujos', 'bancos'];

    public function __invoke(Request $r, ResumenTesoreria $resumen): JsonResponse
    {
        $u = $r->user();
        abort_unless(collect(self::MODULOS)->contains(fn ($m) => Permisos::puede($u, $m, 'ver')), 403, 'Su perfil no tiene permiso para esta acción');
        $d = $r->validate(['empresa_id' => ['nullable', 'integer', 'exists:empresas,id'], 'periodo' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        abort_unless(! ($d['empresa_id'] ?? null) || Alcance::permiteEmpresas($u, [$d['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($resumen->calcular($u, $d['empresa_id'] ?? null, $d['periodo'] ?? null));
    }
}

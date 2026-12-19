<?php

namespace App\Http\Controllers;

use App\Registros\Alcance;
use App\Registros\Permisos;
use App\Tesoreria\CalendarioVencimientos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Calendario mensual de vencimientos de Tesorería. */
class CalendarioTesoreriaController extends Controller
{
    private const MODULOS = ['cobros-pagos', 'deudas', 'rh-obligaciones'];

    public function __invoke(Request $r, CalendarioVencimientos $calendario): JsonResponse
    {
        $u = $r->user();
        abort_unless(collect(self::MODULOS)->contains(fn ($m) => Permisos::puede($u, $m, 'ver')), 403, 'Su perfil no tiene permiso para esta acción');
        $d = $r->validate(['empresa_id' => ['nullable', 'integer', 'exists:empresas,id'], 'periodo' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        abort_unless(empty($d['empresa_id']) || Alcance::permiteEmpresas($u, [$d['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($calendario->mes($u, $d['empresa_id'] ?? null, $d['periodo'] ?? now()->format('Y-m')));
    }
}

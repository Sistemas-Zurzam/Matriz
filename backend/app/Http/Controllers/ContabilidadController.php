<?php

namespace App\Http\Controllers;

use App\Alertas\Alertas;
use App\Contabilidad\CierreMensual;
use App\Contabilidad\CrucesTesoreria;
use App\Contabilidad\EstadoResultados;
use App\Contabilidad\FlujoEfectivo;
use App\Contabilidad\Rentabilidad;
use App\Contabilidad\ReporteContableExcel;
use App\Contabilidad\SituacionFinanciera;
use App\Models\CierreContable;
use App\Models\Empresa;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Estados financieros que se arman a partir de los registros contables. */
class ContabilidadController extends Controller
{
    public function estadoResultados(Request $r, EstadoResultados $estado): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'contab-resultados', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['periodo' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'empresa_id' => ['nullable', 'integer'], 'tipo_corte' => ['nullable', 'in:Cierre real,Real parcial,Proyección']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($estado->generar($r->user(), $f['periodo'], isset($f['empresa_id']) ? (int) $f['empresa_id'] : null, $f['tipo_corte'] ?? null));
    }

    public function rentabilidadGrupo(Request $r, Rentabilidad $rentabilidad): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'contab-resultados', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['periodo' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'empresa_id' => ['nullable', 'integer'], 'area_id' => ['nullable', 'integer'], 'tipo_corte' => ['nullable', 'in:Cierre real,Real parcial,Proyección']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($rentabilidad->grupo($r->user(), $f['periodo'] ?? $rentabilidad->periodoPorDefecto($r->user()), isset($f['empresa_id']) ? (int) $f['empresa_id'] : null, isset($f['area_id']) ? (int) $f['area_id'] : null, $f['tipo_corte'] ?? null));
    }

    public function rentabilidadEmpresa(Request $r, int $empresa, Rentabilidad $rentabilidad): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'contab-resultados', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['periodo' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'comparar' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'tipo_corte' => ['nullable', 'in:Cierre real,Real parcial,Proyección']]);
        $datos = $rentabilidad->empresa($r->user(), $empresa, $f['periodo'] ?? $rentabilidad->periodoPorDefecto($r->user()), $f['comparar'] ?? null, $f['tipo_corte'] ?? null);
        abort_if($datos === null, 404, 'No se encontró la empresa o no tiene acceso a ella');

        return response()->json($datos);
    }

    public function situacionFinanciera(Request $r, SituacionFinanciera $situacion): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'contab-balances', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['fecha' => ['nullable', 'date_format:Y-m-d'], 'empresa_id' => ['nullable', 'integer']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($situacion->generar($r->user(), $f['fecha'] ?? null, isset($f['empresa_id']) ? (int) $f['empresa_id'] : null));
    }

    public function flujoEfectivo(Request $r, FlujoEfectivo $flujo): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'flujos', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['anio' => ['required', 'integer', 'between:2000,2100'], 'empresa_id' => ['nullable', 'integer'], 'tipo_corte' => ['nullable', 'in:Cierre real,Real parcial,Proyección']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($flujo->generar($r->user(), (int) $f['anio'], isset($f['empresa_id']) ? (int) $f['empresa_id'] : null, $f['tipo_corte'] ?? null));
    }

    /** Estado del cierre de cada empresa en un mes, con las condiciones que faltan. */
    public function cierres(Request $r, CierreMensual $cierre): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'contab-resultados', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['periodo' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        $puede = Permisos::puede($r->user(), 'contab-resultados', 'validar');
        $filas = Alcance::aplicar(Empresa::query(), 'empresas', $r->user())->orderBy('razon_social')->get(['id', 'razon_social', 'nombre_comercial'])->map(function ($e) use ($cierre, $f, $puede) {
            $c = CierreContable::with(['cerradoPor', 'reabiertoPor'])->where('empresa_id', $e->id)->where('periodo', $f['periodo'])->first();
            $cond = $cierre->condiciones($e->id, $f['periodo']);

            return ['empresa_id' => $e->id, 'nombre' => $e->nombre_comercial ?: $e->razon_social, 'cerrado' => (bool) $c?->cerrado, 'cerrado_por' => $c?->cerradoPor?->name, 'cerrado_en' => $c?->cerrado_en,
                'reaperturas' => $c?->reaperturas ?? 0, 'ultimo_motivo' => $c?->motivo_reapertura, 'reabierto_por' => $c?->reabiertoPor?->name, 'condiciones' => $cond,
                'puede_cerrar' => $puede && ! $c?->cerrado && ! in_array(false, array_column($cond, 'cumple'), true)];
        });

        return response()->json(['periodo' => $f['periodo'], 'puede_gestionar' => $puede, 'empresas' => $filas]);
    }

    public function cerrarMes(Request $r, CierreMensual $cierre): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'contab-resultados', 'validar'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['empresa_id' => ['required', 'integer', 'exists:empresas,id'], 'periodo' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        abort_unless(Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');
        abort_if(CierreMensual::estaCerrado($f['empresa_id'], $f['periodo']), 409, 'Ese mes ya está cerrado.');
        $faltan = collect($cierre->condiciones($f['empresa_id'], $f['periodo']))->where('cumple', false)->pluck('texto')->all();
        abort_if($faltan, 409, 'No se puede cerrar: '.implode('; ', $faltan).'.');

        return response()->json($cierre->cerrar($f['empresa_id'], $f['periodo'], $r->user()));
    }

    public function reabrirMes(Request $r, CierreMensual $cierre): JsonResponse
    {
        abort_unless($r->user()->role === Permisos::PERFIL_TOTAL, 403, 'Solo Gerencia puede reabrir un mes cerrado');
        $f = $r->validate(['empresa_id' => ['required', 'integer', 'exists:empresas,id'], 'periodo' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'motivo' => ['required', 'string', 'min:10', 'max:500']]);
        $c = CierreContable::where('empresa_id', $f['empresa_id'])->where('periodo', $f['periodo'])->where('cerrado', true)->first();
        abort_unless($c, 409, 'Ese mes no está cerrado.');

        return response()->json($cierre->reabrir($c, $f['motivo'], $r->user()));
    }

    public function cruces(Request $r, CrucesTesoreria $cruces): JsonResponse
    {
        $f = $r->validate(['fecha' => ['nullable', 'date_format:Y-m-d'], 'empresa_id' => ['nullable', 'integer']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($cruces->generar($r->user(), $f['fecha'] ?? null, isset($f['empresa_id']) ? (int) $f['empresa_id'] : null));
    }

    /** Abre una alerta (plan de acción) por un cruce que no coincide. No duplica si ya hay una abierta para el mismo hecho. */
    public function alertaCruce(Request $r, CrucesTesoreria $cruces): JsonResponse
    {
        $f = $r->validate(['empresa_id' => ['required', 'integer', 'exists:empresas,id'], 'fecha' => ['required', 'date_format:Y-m-d'], 'cruce' => ['required', 'in:'.implode(',', array_keys(CrucesTesoreria::CRUCES))]]);
        abort_unless(Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');
        abort_unless(Permisos::puede($r->user(), 'alertas', 'crear') && Permisos::puede($r->user(), 'contab-balances', 'ver') && Permisos::puede($r->user(), CrucesTesoreria::CRUCES[$f['cruce']]['recurso'], 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $c = $cruces->cruce($r->user(), $f['cruce'], $f['empresa_id'], $f['fecha']);
        abort_unless($c['estado'] === 'Difiere', 422, 'Ese cruce no tiene diferencia que regularizar.');
        $a = Alertas::abrir('CRZ', sprintf('cruce:%d:%s:%s', $f['empresa_id'], $f['fecha'], $f['cruce']), [
            'area' => 'Contabilidad', 'titulo' => sprintf('Conciliar %s al %s', mb_strtolower(CrucesTesoreria::CRUCES[$f['cruce']]['nombre']), date('d/m/Y', strtotime($f['fecha']))),
            'descripcion' => sprintf('Contabilidad registra S/ %s y Tesorería S/ %s (diferencia S/ %s). Revisar cuál de los dos registros corregir.', number_format($c['contable'], 2), number_format($c['tesoreria'], 2), number_format($c['diferencia'], 2)),
            'importe' => abs($c['diferencia']), 'prioridad' => 'Media', 'fecha_limite' => now()->addDays(7)->toDateString(), 'empresa_id' => $f['empresa_id'], 'creado_por' => $r->user()->id,
        ]);

        return response()->json($a, 201);
    }

    /** Excel de un estado financiero; recibe los mismos filtros que la pantalla. */
    public function exportar(Request $r, ReporteContableExcel $excel, string $reporte)
    {
        abort_unless(isset(ReporteContableExcel::REPORTES[$reporte]), 404);
        $f = $r->validate([
            'periodo' => [$reporte === 'estado-resultados' ? 'required' : 'prohibited', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'anio' => [$reporte === 'flujo-efectivo' ? 'required' : 'prohibited', 'integer', 'between:2000,2100'],
            'fecha' => [in_array($reporte, ['situacion-financiera', 'cruces'], true) ? 'nullable' : 'prohibited', 'date_format:Y-m-d'],
            'empresa_id' => ['nullable', 'integer'], 'tipo_corte' => [$reporte === 'estado-resultados' ? 'nullable' : 'prohibited', 'in:Cierre real,Real parcial,Proyección'],
        ]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return $excel->descargar($r->user(), $reporte, array_filter($f, fn ($x) => $x !== null));
    }
}

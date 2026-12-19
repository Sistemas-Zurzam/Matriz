<?php

namespace App\Http\Controllers;

use App\Models\Alerta;
use App\Models\Auditoria;
use App\Models\Empresa;
use App\Models\MovimientoBancario;
use App\Models\NtvLinea;
use App\Ntv\ConciliadorNtv;
use App\Ntv\IndicadoresNtv;
use App\Ntv\LectorNtv;
use App\Registros\AccesoRecursos;
use App\Registros\Alcance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Conciliación de notas de venta (NTV): carga de los reportes de origen, cruce con el banco y alertas de diferencias. */
class NtvController extends Controller
{
    private const R = 'ntv-lineas';

    public function __construct(private readonly AccesoRecursos $acceso) {}

    public function importar(Request $r, LectorNtv $lector): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'crear');
        $d = $r->validate([
            'fuente' => ['required', 'in:'.implode(',', array_keys(NtvLinea::FUENTES))],
            'archivo' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx,xls'], 'simular' => ['nullable', 'boolean'],
        ]);
        $simular = $r->boolean('simular');
        $res = $lector->procesar($r->file('archivo')->getRealPath(), $r->file('archivo')->getClientOriginalExtension(), $d['fuente'], $r->user(), $simular);
        ! $simular && $res['ok'] && Auditoria::registrar('importar', self::R, 0, ['fuente' => $d['fuente'], 'creadas' => $res['creadas'], 'archivo' => $r->file('archivo')->getClientOriginalName()]);

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    public function index(Request $r, ConciliadorNtv $c, IndicadoresNtv $ind): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'ver');
        $ev = $c->evaluar();
        $ids = Alcance::ids($r->user());
        $filas = collect($ev['ntvs'])->filter(fn ($x) => $ids === null || in_array($x['empresa_id'], $ids, true));
        $porEstado = $filas->countBy('estado');
        $porTipo = $filas->flatMap(fn ($x) => collect($x['hallazgos'])->pluck('tipo'))->countBy();
        $q = $filas;
        $r->filled('estado') && $q = $q->where('estado', $r->input('estado'));
        $r->filled('empresa_id') && $q = $q->where('empresa_id', (int) $r->input('empresa_id'));
        $r->filled('tipo') && $q = $q->filter(fn ($x) => collect($x['hallazgos'])->contains('tipo', $r->input('tipo')));
        $r->filled('q') && $q = $q->filter(fn ($x) => str_contains(mb_strtolower($x['ntv']), mb_strtolower((string) $r->input('q'))));
        $nombres = Empresa::pluck('razon_social', 'id');
        $totales = ['ventas' => round($filas->where('estado_venta', '!=', 'Anulada')->sum('total'), 2), 'cobros' => round($filas->sum('cobros'), 2),
            'saldo' => round($filas->where('estado', 'Con diferencias')->sum('saldo'), 2)];

        return response()->json([
            'fuentes' => collect(NtvLinea::FUENTES)->map(fn ($t, $k) => ['clave' => $k, 'titulo' => $t, 'lineas' => $ev['fuentes'][$k] ?? 0])->values(),
            'banco_cargado' => $ev['banco_cargado'], 'totales' => $totales, 'indicadores' => $ind->calcular($filas),
            'por_estado' => ['Conciliada' => $porEstado['Conciliada'] ?? 0, 'Con diferencias' => $porEstado['Con diferencias'] ?? 0, 'Anulada' => $porEstado['Anulada'] ?? 0],
            'por_tipo' => collect(ConciliadorNtv::TIPOS)->map(fn ($t, $k) => ['tipo' => $k, 'descripcion' => $t[0], 'area' => $t[1], 'cantidad' => (int) ($porTipo[$k] ?? 0)])->values(),
            'ingresos_sin_ntv' => count($ev['ingresos_sin_ntv']),
            'ntvs' => $q->sortByDesc(fn ($x) => [count($x['hallazgos']), $x['fecha']])->take(500)->map(fn ($x) => $x + ['empresa' => $nombres[$x['empresa_id']] ?? null])->values(),
            'total_ntvs' => $q->count(),
        ]);
    }

    public function detalle(Request $r, ConciliadorNtv $c, string $ntv): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'ver');
        $x = $c->evaluar()['ntvs'][$ntv] ?? abort(404, 'NTV no encontrada');
        abort_unless(Alcance::permiteEmpresas($r->user(), [$x['empresa_id']]), 404, 'NTV no encontrada');
        $ops = NtvLinea::where('ntv', $ntv)->whereNotNull('operacion')->pluck('operacion')->map(fn ($o) => ltrim(preg_replace('/[^A-Za-z0-9]/', '', $o), '0'))->filter()->all();
        $banco = $ops ? MovimientoBancario::where('importe', '>', 0)->where(fn ($w) => collect($ops)->each(fn ($o) => $w->orWhere('nro_documento', 'like', "%$o")))->get(['id', 'fecha', 'nro_documento', 'concepto', 'importe'])
            : collect();

        return response()->json($x + [
            'empresa' => Empresa::where('id', $x['empresa_id'])->value('razon_social'),
            'lineas' => NtvLinea::where('ntv', $ntv)->orderBy('fuente')->orderBy('id')->get()->map(fn ($l) => $l->only(['id', 'fuente', 'fecha', 'importe', 'importe_aux', 'importe_sep', 'compensacion', 'estado_fuente', 'tipo', 'medio', 'cuenta', 'operacion', 'documento', 'fecha_aux', 'datos'])),
            'banco' => $banco,
            'alertas' => Alerta::with('responsable')->where('ntv', $ntv)->orderByDesc('id')->get(),
        ]);
    }

    /** Vuelve a cruzar todo y abre las alertas de las diferencias (sin duplicar las abiertas). */
    public function conciliar(Request $r, ConciliadorNtv $c): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'crear');
        $ev = $c->evaluar();
        abort_if(empty($ev['ntvs']), 422, 'Primero cargue el reporte comercial (NTV)');
        $res = $c->sincronizarAlertas($ev, $r->user()->id);
        Auditoria::registrar('conciliar', self::R, 0, $res);

        return response()->json($res + ['ntvs' => count($ev['ntvs']), 'con_diferencias' => collect($ev['ntvs'])->where('estado', 'Con diferencias')->count()]);
    }
}

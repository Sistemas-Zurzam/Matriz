<?php

namespace App\Http\Controllers;

use App\Models\Alerta;
use App\Models\Banco;
use App\Models\CobroPago;
use App\Models\Deuda;
use App\Models\Dotacion;
use App\Models\Empresa;
use App\Models\Flujo;
use App\Registros\Alcance;
use App\Registros\Permisos;
use App\Registros\Recursos;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Indicadores del panel. Cada bloque solo se calcula si el rol puede leer ese registro.
 * Regla de la Matriz: no se asume cero; lo incompleto se excluye de la suma y se cuenta aparte.
 */
class PanelController extends Controller
{
    private function puede(Request $r, string $recurso): bool
    {
        return Permisos::puede($r->user(), $recurso, 'ver');
    }

    /** Consulta de un modelo limitada a las empresas del usuario. */
    private function q(Request $r, string $modelo, string $recurso)
    {
        return Alcance::aplicar($modelo::query(), $recurso, $r->user());
    }

    /** Revisión vencida, licencias por vencer, RUC suspendido o no habido. Solo con datos registrados. */
    private function alertas(Request $r): array
    {
        $hoy = now()->startOfDay();
        $items = [];
        $sinRevision = 0;
        foreach ($this->q($r, Empresa::class, 'empresas')->orderBy('razon_social')->get() as $e) {
            $base = ['empresa_id' => $e->id, 'empresa' => $e->razon_social];
            if (in_array($e->estado_ruc, ['Suspensión temporal', 'Baja'], true)) {
                $items[] = $base + ['tipo' => 'RUC', 'nivel' => 'alta', 'detalle' => "Estado del RUC: {$e->estado_ruc}"];
            }
            if (in_array($e->condicion_tributaria, ['No habido', 'No hallado'], true)) {
                $items[] = $base + ['tipo' => 'RUC', 'nivel' => 'alta', 'detalle' => "Condición tributaria: {$e->condicion_tributaria}"];
            }
            if ($e->licencias_vence) {
                $dias = (int) $hoy->diffInDays(Carbon::parse($e->licencias_vence)->startOfDay(), false);
                if ($dias < 0) {
                    $items[] = $base + ['tipo' => 'Licencia', 'nivel' => 'alta', 'detalle' => 'Licencia vencida hace '.abs($dias).' días'];
                } elseif ($dias <= 30) {
                    $items[] = $base + ['tipo' => 'Licencia', 'nivel' => 'media', 'detalle' => $dias === 0 ? 'La licencia vence hoy' : "La licencia vence en $dias días"];
                }
            }
            if ($e->fecha_ultima_revision) {
                $dias = (int) Carbon::parse($e->fecha_ultima_revision)->startOfDay()->diffInDays($hoy, false);
                if ($dias > 90) {
                    $items[] = $base + ['tipo' => 'Revisión', 'nivel' => 'media', 'detalle' => "Última revisión hace $dias días"];
                }
            } else {
                $sinRevision++;
            }
        }
        $orden = ['alta' => 0, 'media' => 1];
        usort($items, fn ($a, $b) => $orden[$a['nivel']] <=> $orden[$b['nivel']] ?: strcmp($a['empresa'], $b['empresa']));

        return ['total' => count($items), 'sin_revision' => $sinRevision, 'items' => array_slice($items, 0, 30)];
    }

    /** Desglose por empresa con su detalle: lo que se abre al tocar una tarjeta del panel. @param callable $monto @param callable $texto */
    private function desglose($filas, callable $monto, callable $texto, $nombres): array
    {
        return $filas->groupBy('empresa_id')->map(function ($g, $id) use ($monto, $texto, $nombres) {
            return ['empresa' => $nombres[$id] ?? '—', 'monto' => round($g->sum($monto), 2), 'cantidad' => $g->count(),
                'items' => $g->sortByDesc($monto)->take(8)->map(fn ($x) => ['texto' => $texto($x), 'monto' => round((float) $monto($x), 2)])->values()->all()];
        })->sortByDesc('monto')->values()->all();
    }

    public function __invoke(Request $r): JsonResponse
    {
        $nombresEmp = Empresa::pluck('razon_social', 'id');
        $d = ['alertas' => $this->alertas($r), 'liquidez' => null, 'deuda' => null, 'por_cobrar_vencido' => null, 'costo_laboral' => null, 'grafico' => null, 'pendientes' => []];

        if ($this->puede($r, 'bancos') && ($corte = $this->q($r, Banco::class, 'bancos')->max('fecha_corte'))) {
            $filas = $this->q($r, Banco::class, 'bancos')->where('fecha_corte', $corte)->get();
            $ok = $filas->filter(fn ($b) => $b->disponible !== null);
            $d['liquidez'] = ['monto' => round($ok->sum(fn ($b) => (float) $b->disponible), 2), 'corte' => substr((string) $corte, 0, 10),
                'incompletos' => $filas->count() - $ok->count(),
                'desglose' => $this->desglose($ok, fn ($b) => (float) $b->disponible, fn ($b) => (string) $b->banco, $nombresEmp)];
        }
        if ($this->puede($r, 'deudas')) {
            $vig = $this->q($r, Deuda::class, 'deudas')->where(fn ($q) => $q->whereNull('estado_deuda')->orWhere('estado_deuda', '!=', 'Cancelado'))->get();
            $d['deuda'] = ['monto' => round($vig->sum(fn ($x) => (float) $x->capital_pendiente), 2), 'cantidad' => $vig->count(),
                'desglose' => $this->desglose($vig, fn ($x) => (float) $x->capital_pendiente, fn ($x) => (string) $x->acreedor, $nombresEmp)];
        }
        if ($this->puede($r, 'cobros-pagos')) {
            $venc = $this->q($r, CobroPago::class, 'cobros-pagos')->where('tipo', 'Cobrar')->whereNotNull('fecha_vencimiento')->whereNotNull('fecha_corte')->whereColumn('fecha_vencimiento', '<', 'fecha_corte')
                ->select(['id', 'empresa_id', 'contraparte', 'documento', 'saldo', 'fecha_vencimiento', 'fecha_corte'])->toBase()->get()
                ->each(fn ($c) => $c->dias_atraso = (int) round((strtotime(substr((string) $c->fecha_corte, 0, 10).' UTC') - strtotime(substr((string) $c->fecha_vencimiento, 0, 10).' UTC')) / 86400));
            $d['por_cobrar_vencido'] = ['monto' => round($venc->sum(fn ($c) => (float) $c->saldo), 2), 'cantidad' => $venc->count(),
                'desglose' => $this->desglose($venc, fn ($c) => (float) $c->saldo, fn ($c) => "$c->contraparte · $c->documento · {$c->dias_atraso} días", $nombresEmp)];
        }
        if ($this->puede($r, 'dotacion') && ($per = $this->q($r, Dotacion::class, 'dotacion')->max('periodo'))) {
            $filas = $this->q($r, Dotacion::class, 'dotacion')->where('periodo', $per)->get();
            $ok = $filas->filter(fn ($x) => $x->costo_total !== null);
            $d['costo_laboral'] = ['monto' => round($ok->sum(fn ($x) => (float) $x->costo_total), 2), 'periodo' => $per,
                'personas' => (int) $filas->sum('personas'), 'incompletos' => $filas->count() - $ok->count(),
                'desglose' => $this->desglose($ok, fn ($x) => (float) $x->costo_total, fn ($x) => ($x->area ?? 'Sin área').' · '.(int) $x->personas.' persona(s)', $nombresEmp)];

            if ($this->puede($r, 'flujos')) {
                $nombres = $this->q($r, Empresa::class, 'empresas')->pluck('razon_social', 'id');
                $cobros = $this->q($r, Flujo::class, 'flujos')->where('periodo', $per)->where('entrada_salida', 'Entrada')->where('categoria', 'Ventas')->get()->groupBy('empresa_id');
                $costos = $ok->groupBy('empresa_id');
                $d['grafico'] = ['periodo' => $per, 'empresas' => collect($nombres->keys())
                    ->filter(fn ($id) => $cobros->has($id) || $costos->has($id))->values()
                    ->map(fn ($id) => ['empresa' => $nombres[$id], 'cobros' => round($cobros->get($id, collect())->sum(fn ($f) => (float) $f->importe), 2),
                        'costo_laboral' => round($costos->get($id, collect())->sum(fn ($x) => (float) $x->costo_total), 2)])->all()];
            }
        }

        if ($this->puede($r, 'alertas')) {
            $al = Alcance::aplicar(Alerta::query(), 'alertas', $r->user())->where('estado', '!=', 'Cerrada')->with('responsable')->get();
            $d['plan_accion'] = [
                'abiertas' => $al->where('estado', 'Abierta')->count(), 'con_evidencia' => $al->where('estado', 'Con evidencia')->count(),
                'vencidas' => $al->where('vencida', true)->count(), 'mias' => $al->where('responsable_id', $r->user()->id)->count(),
                'items' => $al->sortBy([['vencida', 'desc'], ['fecha_limite', 'asc']])->take(8)->map(fn ($a) => ['id' => $a->id, 'titulo' => $a->titulo, 'responsable' => $a->responsable?->name,
                    'fecha_limite' => $a->fecha_limite?->toDateString(), 'vencida' => $a->vencida, 'estado' => $a->estado, 'prioridad' => $a->prioridad])->values()->all(),
            ];
        }

        if (collect(Recursos::recursos())->contains(fn ($def, $n) => empty($def['sin_validacion']) && Permisos::puede($r->user(), $n, 'validar'))) {
            $nombres = Empresa::pluck('razon_social', 'id');
            $detalle = ['bancos' => fn ($x) => "$x->banco · ".substr((string) $x->fecha_corte, 0, 10), 'deudas' => fn ($x) => "$x->acreedor · S/ $x->capital_pendiente",
                'cobros-pagos' => fn ($x) => "$x->documento · S/ $x->saldo", 'flujos' => fn ($x) => "$x->periodo · $x->categoria", 'transferencias-internas' => fn ($x) => "$x->referencia · S/ $x->importe",
                'dotacion' => fn ($x) => "$x->periodo · $x->area", 'rh-obligaciones' => fn ($x) => "$x->categoria · $x->caso", 'saldos-diarios' => fn ($x) => substr((string) $x->fecha, 0, 10).' · S/ '.$x->saldo_cierre, 'empresas' => fn ($x) => $x->ruc, 'socios' => fn ($x) => "$x->socio · ".($x->participacion_directa ?? '—').'%'];
            $todos = collect();
            foreach (Recursos::recursos() as $nombre => $def) {
                if (! empty($def['sin_validacion']) || ! Permisos::puede($r->user(), $nombre, 'validar')) {
                    continue;      // solo lo que este usuario puede validar
                }
                foreach (Alcance::aplicar($def['modelo']::whereIn('estado', ['Registrado', 'En revisión', 'Aprobado']), $nombre, $r->user())->latest('id')->limit(8)->get() as $x) {
                    $todos->push(['recurso' => $nombre, 'titulo' => Recursos::TITULOS[$nombre], 'id' => $x->id, 'creado' => (string) $x->created_at,
                        'empresa' => $nombres[$x->empresa_id ?? 0] ?? ($nombre === 'empresas' ? $x->razon_social : '—'), 'detalle' => isset($detalle[$nombre]) ? $detalle[$nombre]($x) : substr((string) ($x->fecha ?? $x->periodo ?? ''), 0, 10).' · #'.$x->id, 'propio' => $x->creado_por === $r->user()->id]);
                }
            }
            $d['pendientes'] = $todos->sortByDesc('creado')->take(8)->values()->all();
            $d['total_pendientes'] = $todos->count();
        }

        return response()->json($d);
    }
}

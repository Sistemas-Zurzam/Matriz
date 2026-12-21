<?php

namespace App\RecursosHumanos;

use App\Models\ContabResultado;
use App\Models\Dotacion;
use App\Models\RhIndicador;
use App\Models\RhObligacion;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Resumen agregado de Recursos Humanos: costo laboral y personas por empresa, departamento y modalidad, y obligaciones laborales.
 * Solo datos agregados: ni datos personales ni nominales. Una fila sin todos sus importes cuenta como incompleta, nunca como cero.
 */
final class ResumenRecursosHumanos
{
    public const DIAS_PROXIMOS = 60;

    /** Diferencia (en soles) que se tolera entre RR. HH. y contabilidad por redondeos. */
    public const TOLERANCIA_CUADRE = 1.0;

    /** @return array<string, mixed> */
    public function generar(User $u, int $anio, ?string $mes = null): array
    {
        $filas = Alcance::aplicar(Dotacion::query(), 'dotacion', $u)->with('empresa:id,razon_social')
            ->where('periodo', 'like', $anio.'-%')
            ->when($mes, fn ($q) => $q->where('periodo', $anio.'-'.$mes))
            ->get();

        $ultimo = $filas->max('periodo');
        $delUltimo = $filas->where('periodo', $ultimo);
        $incompletas = $filas->filter(fn ($r) => $r->costo_total === null);

        $obligaciones = Permisos::puede($u, 'rh-obligaciones', 'ver') ? $this->obligaciones($u) : null;

        return [
            'anio' => $anio, 'mes' => $mes, 'ultimo_periodo' => $ultimo,
            'estado' => $filas->isNotEmpty() && $filas->every(fn ($r) => $r->esValidado()) ? 'Validado' : 'Preliminar',
            'totales' => [
                'costo' => round($filas->sum(fn ($r) => (float) $r->costo_total), 2),
                'incompletas' => $incompletas->count(),
                'personas' => (int) $delUltimo->sum('personas'),
                'planilla' => (int) $delUltimo->where('modalidad', 'Planilla')->sum('personas'),
                'terceros' => (int) $delUltimo->whereIn('modalidad', ['Honorarios', 'Tercero'])->sum('personas'),
                'por_verificar' => (int) $delUltimo->where('modalidad', 'Por verificar')->sum('personas'),
            ],
            'por_empresa' => $this->agrupar($filas, fn ($r) => $r->empresa?->razon_social ?? '—', $ultimo),
            'por_departamento' => $this->agrupar($filas, fn ($r) => $r->area ?? 'Sin departamento', $ultimo),
            'por_modalidad' => $this->agrupar($filas, fn ($r) => $r->modalidad, $ultimo),
            'mensual' => $filas->groupBy('periodo')->sortKeys()->map(fn ($g, $p) => ['periodo' => $p, 'costo' => round($g->sum(fn ($r) => (float) $r->costo_total), 2), 'incompletas' => $g->filter(fn ($r) => $r->costo_total === null)->count()])->values(),
            'obligaciones' => $obligaciones,
            'contratos' => $obligaciones ? $this->contratos($u) : null,
            'cumplimiento' => $obligaciones ? $this->cumplimiento($u) : null,
            'beneficios' => $obligaciones ? $this->beneficios($u, $filas) : null,
            'indicadores' => Permisos::puede($u, 'rh-indicadores', 'ver') ? $this->indicadores($u, $anio, $mes) : null,
            'cuadre' => $this->cuadre($filas),
            'productividad' => Permisos::puede($u, 'contab-resultados', 'ver') ? $this->productividad($u, $filas) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function agrupar(Collection $filas, callable $clave, ?string $ultimo): array
    {
        return $filas->groupBy($clave)->map(fn (Collection $g, $k) => [
            'grupo' => (string) $k,
            'personas' => (int) $g->where('periodo', $ultimo)->sum('personas'),
            'costo' => round($g->sum(fn ($r) => (float) $r->costo_total), 2),
            'incompletas' => $g->filter(fn ($r) => $r->costo_total === null)->count(),
        ])->sortByDesc('costo')->values()->all();
    }

    /**
     * Obligaciones laborales sin atender: las críticas y las que vencen pronto o ya vencieron.
     *
     * @return array<string, mixed>
     */
    private function obligaciones(User $u): array
    {
        $hoy = Carbon::today();
        $pendientes = Alcance::aplicar(RhObligacion::query(), 'rh-obligaciones', $u)->with('empresa:id,razon_social')
            ->where(fn ($q) => $q->whereNull('estado_caso')->orWhere('estado_caso', '!=', 'Atendido'))->get();

        $lista = $pendientes->filter(fn ($o) => $o->prioridad === 'Crítica' || ($o->vencimiento && Carbon::parse($o->vencimiento)->diffInDays($hoy, false) >= -self::DIAS_PROXIMOS))
            ->map(function ($o) use ($hoy) {
                $dias = $o->vencimiento ? (int) $hoy->diffInDays(Carbon::parse($o->vencimiento), false) : null;

                return ['id' => $o->id, 'empresa' => $o->empresa?->razon_social ?? '—', 'categoria' => $o->categoria, 'caso' => $o->caso, 'prioridad' => $o->prioridad,
                    'monto' => $o->monto !== null ? (float) $o->monto : null, 'vence' => $o->vencimiento ? Carbon::parse($o->vencimiento)->toDateString() : null, 'dias' => $dias];
            })->sortBy(fn ($o) => $o['dias'] ?? PHP_INT_MAX)->values()->all();

        return ['pendientes' => $pendientes->count(), 'criticas' => $pendientes->where('prioridad', 'Crítica')->count(), 'lista' => $lista];
    }

    /** @return Collection<int, RhObligacion> */
    private function sinAtender(User $u, ?string $categoria = null): Collection
    {
        return Alcance::aplicar(RhObligacion::query(), 'rh-obligaciones', $u)->when($categoria, fn ($q) => $q->where('categoria', $categoria))
            ->where(fn ($q) => $q->whereNull('estado_caso')->orWhere('estado_caso', '!=', 'Atendido'))->get();
    }

    /**
     * Contratos por vencer: las obligaciones de categoría «Contratos» sin atender, según su vencimiento. Las personas sin dato no se cuentan como cero.
     *
     * @return array<string, mixed>
     */
    private function contratos(User $u): array
    {
        $hoy = Carbon::today();
        $tramos = ['vencidos' => ['casos' => 0, 'personas' => 0], 'hasta_30' => ['casos' => 0, 'personas' => 0], 'hasta_60' => ['casos' => 0, 'personas' => 0], 'hasta_90' => ['casos' => 0, 'personas' => 0]];
        $sinFecha = 0;
        foreach ($this->sinAtender($u, 'Contratos') as $o) {
            if (! $o->vencimiento) {
                $sinFecha++;

                continue;
            }
            $d = (int) $hoy->diffInDays(Carbon::parse($o->vencimiento), false);
            $t = $d < 0 ? 'vencidos' : ($d <= 30 ? 'hasta_30' : ($d <= 60 ? 'hasta_60' : ($d <= 90 ? 'hasta_90' : null)));
            if ($t) {
                $tramos[$t]['casos']++;
                $tramos[$t]['personas'] += (int) $o->personas;
            }
        }

        return $tramos + ['sin_fecha' => $sinFecha];
    }

    /**
     * Cumplimiento: de las obligaciones laborales que ya vencieron, qué porcentaje está atendido. Sin ninguna vencida no hay porcentaje (no se asume 100 %).
     *
     * @return array{vencidas: int, atendidas: int, porcentaje: ?float, por_categoria: list<array<string, mixed>>}
     */
    private function cumplimiento(User $u): array
    {
        $vencidas = Alcance::aplicar(RhObligacion::query(), 'rh-obligaciones', $u)->whereNotNull('vencimiento')->whereDate('vencimiento', '<=', Carbon::today())->get();
        $pct = fn (Collection $c) => $c->isEmpty() ? null : round($c->where('estado_caso', 'Atendido')->count() / $c->count() * 100, 1);

        return [
            'vencidas' => $vencidas->count(), 'atendidas' => $vencidas->where('estado_caso', 'Atendido')->count(), 'porcentaje' => $pct($vencidas),
            'por_categoria' => $vencidas->groupBy('categoria')->map(fn (Collection $g, $k) => ['categoria' => (string) $k, 'vencidas' => $g->count(), 'atendidas' => $g->where('estado_caso', 'Atendido')->count(), 'porcentaje' => $pct($g)])->sortBy('categoria')->values()->all(),
        ];
    }

    /**
     * Liquidaciones y provisiones: lo pendiente de beneficios sociales por categoría (importe confirmado y estimado por separado, lo por determinar aparte)
     * y la provisión registrada en dotación en el periodo consultado.
     *
     * @return array<string, mixed>
     */
    private function beneficios(User $u, Collection $dotacion): array
    {
        $filas = [];
        foreach (['CTS', 'Gratificación', 'Vacaciones', 'Liquidaciones'] as $cat) {
            $g = $this->sinAtender($u, $cat);
            $confirmado = $g->filter(fn ($o) => $o->monto !== null && $o->base_importe === 'Confirmado');
            $estimado = $g->filter(fn ($o) => $o->monto !== null && $o->base_importe !== 'Confirmado');
            $filas[] = ['categoria' => $cat, 'casos' => $g->count(), 'confirmado' => round($confirmado->sum(fn ($o) => (float) $o->monto), 2), 'estimado' => round($estimado->sum(fn ($o) => (float) $o->monto), 2),
                'por_determinar' => $g->filter(fn ($o) => $o->monto === null)->count()];
        }
        $conProvision = $dotacion->filter(fn ($r) => $r->provision !== null);

        return ['pendientes' => $filas, 'provision_registrada' => $conProvision->isEmpty() ? null : round($conProvision->sum(fn ($r) => (float) $r->provision), 2), 'filas_sin_provision' => $dotacion->count() - $conProvision->count()];
    }

    /**
     * Ausentismo y rotación que RR. HH. registra por empresa y mes. El promedio es simple, solo de las empresas que informaron.
     *
     * @return array<string, mixed>
     */
    private function indicadores(User $u, int $anio, ?string $mes): array
    {
        $filas = Alcance::aplicar(RhIndicador::query(), 'rh-indicadores', $u)->with('empresa:id,razon_social')->where('periodo', 'like', $anio.'-%')->when($mes, fn ($q) => $q->where('periodo', $anio.'-'.$mes))->get();
        $media = fn (Collection $c, string $k) => ($v = $c->filter(fn ($r) => $r->$k !== null)->map(fn ($r) => (float) $r->$k))->isEmpty() ? null : round($v->avg(), 2);
        $ultimo = $filas->max('periodo');

        return [
            'ultimo_periodo' => $ultimo,
            'ausentismo' => $media($filas->where('periodo', $ultimo), 'ausentismo'), 'rotacion' => $media($filas->where('periodo', $ultimo), 'rotacion'),
            'por_empresa' => $filas->where('periodo', $ultimo)->map(fn ($r) => ['empresa' => $r->empresa?->razon_social ?? '—', 'ausentismo' => $r->ausentismo !== null ? (float) $r->ausentismo : null, 'rotacion' => $r->rotacion !== null ? (float) $r->rotacion : null])->sortBy('empresa')->values()->all(),
            'mensual' => $filas->groupBy('periodo')->sortKeys()->map(fn (Collection $g, $p) => ['periodo' => $p, 'ausentismo' => $media($g, 'ausentismo'), 'rotacion' => $media($g, 'rotacion'), 'empresas' => $g->count()])->values()->all(),
        ];
    }

    /**
     * Productividad = ingresos propios (sin ventas entre vinculadas) ÷ personas del mes, por empresa. Solo para perfiles que ven resultados contables.
     * Usa el último mes que tiene dotación e ingresos registrados. Si a una empresa le falta el ingreso o las personas queda sin dato;
     * el total del grupo suma solo las empresas que tienen ambos.
     *
     * @return array<string, mixed>
     */
    private function productividad(User $u, Collection $dotacion): array
    {
        $periodo = null;
        $ingresos = collect();
        foreach ($dotacion->pluck('periodo')->unique()->sortDesc() as $p) {
            $ingresos = Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)->where('periodo', $p)->where('clasificacion', 'Ingreso')->where('vinculada', false)
                ->selectRaw('empresa_id, SUM(importe_sin_igv) as total')->groupBy('empresa_id')->pluck('total', 'empresa_id');
            if ($ingresos->isNotEmpty()) {
                $periodo = $p;
                break;
            }
        }
        if (! $periodo) {
            return ['periodo' => null, 'ingresos_por_trabajador' => null, 'empresas_con_dato' => 0, 'por_empresa' => []];
        }
        $delPeriodo = $dotacion->where('periodo', $periodo);
        $filas = [];
        $sumaIng = 0.0;
        $sumaPer = 0;
        foreach ($delPeriodo->groupBy('empresa_id') as $id => $g) {
            $personas = (int) $g->sum('personas');
            $ing = $ingresos->has($id) ? round((float) $ingresos[$id], 2) : null;
            $filas[] = ['empresa' => $g->first()->empresa?->razon_social ?? '—', 'personas' => $personas, 'ingresos' => $ing, 'ingresos_por_trabajador' => ($ing !== null && $personas > 0) ? round($ing / $personas, 2) : null];
            if ($ing !== null && $personas > 0) {
                $sumaIng += $ing;
                $sumaPer += $personas;
            }
        }
        usort($filas, fn ($a, $b) => strcmp($a['empresa'], $b['empresa']));

        return ['periodo' => $periodo, 'ingresos_por_trabajador' => $sumaPer > 0 ? round($sumaIng / $sumaPer, 2) : null, 'empresas_con_dato' => count(array_filter($filas, fn ($f) => $f['ingresos_por_trabajador'] !== null)), 'por_empresa' => $filas];
    }

    /**
     * Cuadre del costo laboral de RR. HH. con el gasto de personal de la contabilidad (cuentas 62), por empresa, en el último mes que tiene ambos.
     * Es solo una comparación: la rentabilidad sigue tomando el personal de la contabilidad. Lo que falta no se asume cero.
     * Del lado contable solo se muestra el total de personal, no el resto de los resultados.
     *
     * @return array<string, mixed>
     */
    private function cuadre(Collection $dotacion): array
    {
        $empresas = $dotacion->pluck('empresa_id')->unique()->all();
        $periodos = $dotacion->pluck('periodo')->unique()->sortDesc()->values();
        $contable = collect();
        $periodo = $periodos->first();
        foreach ($periodos as $p) {
            $c = ContabResultado::query()->whereIn('empresa_id', $empresas)->where('periodo', $p)->where('cuenta_contable', 'like', '62%')->where('clasificacion', '!=', 'Ingreso')
                ->selectRaw('empresa_id, SUM(importe_sin_igv) as total')->groupBy('empresa_id')->pluck('total', 'empresa_id');
            if ($c->isNotEmpty()) {
                $periodo = $p;
                $contable = $c;
                break;
            }
        }
        $filas = [];
        foreach ($dotacion->where('periodo', $periodo)->groupBy('empresa_id') as $id => $g) {
            $incompleto = $g->contains(fn ($r) => $r->costo_total === null);
            $rrhh = $incompleto ? null : round($g->sum(fn ($r) => (float) $r->costo_total), 2);
            $cont = $contable->has($id) ? round((float) $contable[$id], 2) : null;
            $dif = ($rrhh !== null && $cont !== null) ? round($rrhh - $cont, 2) : null;
            $estado = $rrhh === null ? 'Dotación incompleta' : ($cont === null ? 'Sin gasto de personal en contabilidad' : (abs($dif) <= self::TOLERANCIA_CUADRE ? 'Cuadra' : 'Diferencia'));
            $filas[] = ['empresa' => $g->first()->empresa?->razon_social ?? '—', 'rrhh' => $rrhh, 'contabilidad' => $cont, 'diferencia' => $dif, 'estado' => $estado];
        }
        usort($filas, fn ($a, $b) => strcmp($a['empresa'], $b['empresa']));

        return ['periodo' => $periodo, 'con_diferencia' => count(array_filter($filas, fn ($f) => $f['estado'] === 'Diferencia')), 'por_empresa' => $filas];
    }
}

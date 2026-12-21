<?php

namespace App\Contabilidad;

use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\ItemCatalogo;
use App\Models\User;
use App\Registros\Alcance;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rentabilidad del grupo y por empresa/área de un mes. Sale del registro de resultados (no guarda nada):
 *  ingresos = Ingreso · personal = cuentas 62 (gastos de personal) · costos = costos directos + gastos (sin personal)
 *  utilidad = ingresos − costos − personal. El personal NO se toma de «dotacion»: ya está en la contabilidad y se contaría dos veces.
 * En la vista del grupo se eliminan las operaciones entre vinculadas; las filas por empresa conservan todo lo suyo.
 */
final class Rentabilidad
{
    private const SIN_AREA = 0;

    /** @return array<string, mixed> */
    public function grupo(User $u, string $periodo, ?int $empresa = null, ?int $area = null, ?string $corte = null): array
    {
        $empresas = $this->empresas($u, $empresa);
        $ids = $empresas->pluck('id')->all();
        $periodos = [$periodo, $this->desplazar($periodo, -1), $this->desplazar($periodo, -12)];
        $datos = $this->sumas($u, $periodos, $ids, $area, $corte);

        $filas = [];
        $grupo = ['actual' => $this->cero(), 'mes' => $this->cero(), 'anio' => $this->cero()];
        $elim = ['ingresos' => 0.0, 'costos' => 0.0];
        $completo = ['actual' => $this->cero(), 'mes' => $this->cero(), 'anio' => $this->cero()];
        $estados = [];
        $sinDatos = [];
        foreach ($empresas as $e) {
            $v = [];
            foreach (['actual' => $periodo, 'mes' => $periodos[1], 'anio' => $periodos[2]] as $k => $p) {
                $v[$k] = $this->total($datos[$e->id][$p] ?? []);
                $propia = $this->total($datos[$e->id][$p] ?? [], soloNoVinculadas: true);
                $grupo[$k] = $this->sumar($grupo[$k], $propia);
                if ($k === 'actual') {
                    $elim['ingresos'] += $v[$k]['ingresos'] - $propia['ingresos'];
                    $elim['costos'] += ($v[$k]['costos'] + $v[$k]['personal']) - ($propia['costos'] + $propia['personal']);
                }
            }
            $a = $v['actual'];
            $incompleto = $a['ingresos'] > 0 && $a['personal'] == 0.0;
            if (! $incompleto) {
                foreach ($completo as $k => $_) {
                    $completo[$k] = $this->sumar($completo[$k], $this->total($datos[$e->id][['actual' => $periodo, 'mes' => $periodos[1], 'anio' => $periodos[2]][$k]] ?? [], soloNoVinculadas: true));
                }
            }
            $estado = $this->estado($datos[$e->id][$periodo] ?? []);
            if ($estado === 'Sin datos') {
                $sinDatos[] = $e->nombre_comercial ?: $e->razon_social;

                continue;
            }
            $estados[] = $estado;
            $filas[] = ['id' => $e->id, 'nombre' => $e->nombre_comercial ?: $e->razon_social, 'detalle' => $e->actividad, 'estado' => $estado, 'incompleto' => $incompleto]
                + $this->presentar($a) + ['margen' => $incompleto ? null : $this->margen($a),
                    'utilidad' => $incompleto ? null : round($a['utilidad'], 2),
                    'vs_mes' => $incompleto ? null : $this->variacion($a['utilidad'], $v['mes']['utilidad']), 'vs_anio' => $incompleto ? null : $this->variacion($a['utilidad'], $v['anio']['utilidad'])];
        }

        $g = $grupo['actual'];
        $c = $completo['actual'];
        $incompletas = array_values(array_map(fn ($f) => $f['nombre'], array_filter($filas, fn ($f) => $f['incompleto'])));
        $conDatos = array_values(array_filter($estados, fn ($x) => $x !== 'Sin datos'));
        // Si ninguna empresa con datos tiene el personal completo, la utilidad del grupo no se puede calcular: no se muestra como cero.
        $sinUtilidad = $filas !== [] && count($incompletas) === count($filas);

        return [
            'periodo' => $periodo, 'periodo_mes' => $periodos[1], 'periodo_anio' => $periodos[2],
            'hay_datos' => $conDatos !== [],
            'estado' => ! $conDatos ? 'Sin datos' : (in_array('Preliminar', $conDatos, true) ? 'Preliminar' : (count(array_unique($conDatos)) === 1 && $conDatos[0] === 'Cerrado' ? 'Cerrado' : 'Revisado')),
            'utilidad' => $sinUtilidad ? ['valor' => null, 'vs_mes' => null, 'vs_anio' => null]
                : ['valor' => round($c['utilidad'], 2), 'vs_mes' => $this->variacion($c['utilidad'], $completo['mes']['utilidad']), 'vs_anio' => $this->variacion($c['utilidad'], $completo['anio']['utilidad'])],
            'margen' => $sinUtilidad ? null : $this->margen($c),
            'incompletas' => $incompletas,
            'ingresos' => ['valor' => round($g['ingresos'], 2), 'vs_mes' => $this->variacion($g['ingresos'], $grupo['mes']['ingresos'])],
            'costos' => ['valor' => round($g['costos'], 2), 'vs_mes' => $this->variacion($g['costos'], $grupo['mes']['costos'])],
            'personal' => ['valor' => round($g['personal'], 2), 'vs_mes' => $this->variacion($g['personal'], $grupo['mes']['personal'])],
            'eliminaciones' => ['ingresos' => round($elim['ingresos'], 2), 'costos' => round($elim['costos'], 2)],
            'empresas' => $filas,
            'sin_datos' => $sinDatos,
            'total' => ['ingresos' => round($g['ingresos'], 2), 'costos' => round($g['costos'], 2), 'personal' => $sinUtilidad ? null : round($g['personal'], 2),
                'utilidad' => $sinUtilidad ? null : round($c['utilidad'], 2), 'margen' => $sinUtilidad ? null : $this->margen($c),
                'vs_mes' => $sinUtilidad ? null : $this->variacion($c['utilidad'], $completo['mes']['utilidad']), 'vs_anio' => $sinUtilidad ? null : $this->variacion($c['utilidad'], $completo['anio']['utilidad'])],
            'opciones' => $this->opciones($u),
        ];
    }

    /** @return array<string, mixed>|null null si la empresa no existe o no está en el alcance del usuario */
    public function empresa(User $u, int $empresaId, string $periodo, ?string $comparar = null, ?string $corte = null): ?array
    {
        $e = $this->empresas($u, $empresaId)->first();
        if (! $e) {
            return null;
        }
        $comparar ??= $this->desplazar($periodo, -1);
        $seis = array_map(fn ($i) => $this->desplazar($periodo, -$i), [5, 4, 3, 2, 1, 0]);
        $datos = $this->sumas($u, array_values(array_unique([...$seis, $comparar])), [$e->id], null, $corte)[$e->id] ?? [];

        $porArea = fn (string $p) => $datos[$p] ?? [];
        $actual = $this->total($porArea($periodo));
        $previo = $this->total($porArea($comparar));
        $areas = [];
        $nombres = ItemCatalogo::query()->where('tipo', 'centro_costo')->pluck('nombre', 'id');
        $ids = array_unique(array_merge(array_keys($porArea($periodo)), array_keys($porArea($comparar))));
        foreach ($ids as $aid) {
            $a = $this->total([$aid => $porArea($periodo)[$aid] ?? []]);
            $b = $this->total([$aid => $porArea($comparar)[$aid] ?? []]);
            $areas[] = ['id' => $aid ?: null, 'nombre' => $aid === self::SIN_AREA ? 'Sin área asignada' : ($nombres[$aid] ?? 'Área '.$aid), 'soporte' => $a['ingresos'] == 0.0]
                + $this->presentar($a) + ['costos_directos' => round($a['costos_directos'], 2), 'gastos' => round($a['gastos'], 2), 'utilidad' => round($a['utilidad'], 2), 'margen' => $a['ingresos'] > 0 ? $this->margen($a) : null,
                    'vs' => $this->variacion($a['utilidad'], $b['utilidad'])];
        }
        usort($areas, fn ($x, $y) => [$x['soporte'], -$x['ingresos'], $x['nombre']] <=> [$y['soporte'], -$y['ingresos'], $y['nombre']]);

        $serie = array_map(fn ($p) => ['periodo' => $p, 'utilidad' => $this->utilidadSerie($porArea($p)), 'rol' => $p === $periodo ? 'elegido' : ($p === $comparar ? 'comparacion' : 'otro')], $seis);
        $incompleto = $actual['ingresos'] > 0 && $actual['personal'] == 0.0;
        $costoTotal = $actual['costos_directos'] + $actual['personal'] + $actual['gastos'];
        $partes = fn (float $x) => ['monto' => round($x, 2), 'porcentaje' => $costoTotal > 0 ? round($x / $costoTotal * 100, 1) : null];
        $kpi = fn (string $k) => ['valor' => round($actual[$k], 2), 'vs' => $this->variacion($actual[$k], $previo[$k])];

        return [
            'empresa' => ['id' => $e->id, 'nombre' => $e->nombre_comercial ?: $e->razon_social, 'detalle' => $e->actividad],
            'periodo' => $periodo, 'comparar' => $comparar, 'estado' => $this->estado($porArea($periodo)), 'hay_datos' => $this->estado($porArea($periodo)) !== 'Sin datos',
            'incompleto' => $incompleto,
            'kpis' => ['ingresos' => $kpi('ingresos'), 'costos_directos' => $kpi('costos_directos'), 'personal' => $incompleto ? ['valor' => null, 'vs' => null] : $kpi('personal'),
                'utilidad' => $incompleto ? ['valor' => null, 'vs' => null, 'margen' => null] : $kpi('utilidad') + ['margen' => $actual['ingresos'] > 0 ? $this->margen($actual) : null]],
            'areas' => $areas,
            'total' => ['ingresos' => round($actual['ingresos'], 2), 'costos_directos' => round($actual['costos_directos'], 2), 'personal' => round($actual['personal'], 2), 'gastos' => round($actual['gastos'], 2),
                'utilidad' => $incompleto ? null : round($actual['utilidad'], 2), 'margen' => ($incompleto || $actual['ingresos'] <= 0) ? null : $this->margen($actual), 'vs' => $incompleto ? null : $this->variacion($actual['utilidad'], $previo['utilidad'])],
            'serie' => $serie,
            'composicion' => ['total' => round($costoTotal, 2), 'costos_directos' => $partes($actual['costos_directos']), 'personal' => $partes($actual['personal']), 'gastos' => $partes($actual['gastos'])],
            'opciones' => $this->opciones($u),
        ];
    }

    /** El último mes con resultados registrados dentro del alcance del usuario; si no hay ninguno, el mes actual. */
    public function periodoPorDefecto(User $u): string
    {
        return Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)->toBase()->max('periodo') ?: now()->format('Y-m');
    }

    /** @return Collection<int, Empresa> */
    private function empresas(User $u, ?int $empresa)
    {
        return Alcance::aplicar(Empresa::query(), 'empresas', $u)->when($empresa, fn ($q) => $q->where('id', $empresa))->orderBy('razon_social')->get(['id', 'razon_social', 'nombre_comercial', 'actividad']);
    }

    /** @return array<string, mixed> */
    private function opciones(User $u): array
    {
        $periodos = Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)->toBase()->select('periodo')->distinct()->orderByDesc('periodo')->limit(36)->pluck('periodo')->all();

        return [
            'empresas' => $this->empresas($u, null)->map(fn ($e) => ['id' => $e->id, 'nombre' => $e->nombre_comercial ?: $e->razon_social])->values()->all(),
            'areas' => ItemCatalogo::query()->where('tipo', 'centro_costo')->orderBy('nombre')->get(['id', 'nombre'])->map(fn ($a) => ['id' => $a->id, 'nombre' => $a->nombre])->all(),
            'periodos' => $periodos,
        ];
    }

    /**
     * Sumas por empresa → periodo → área (0 = sin área) → [vinculada][línea].
     *
     * @param  string[]  $periodos
     * @param  int[]  $empresaIds
     * @return array<int, array<string, array<int, array<string, mixed>>>>
     */
    private function sumas(User $u, array $periodos, array $empresaIds, ?int $area, ?string $corte): array
    {
        $personal = "case when cuenta_contable like '62%' then 1 else 0 end";
        $filas = Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)->whereIn('periodo', $periodos)->whereIn('empresa_id', $empresaIds)
            ->whereIn('clasificacion', ['Ingreso', 'Costo directo', 'Gasto operativo', 'Gasto financiero'])
            ->when($area, fn ($q) => $q->where('centro_costo_id', $area))->when($corte, fn ($q) => $q->where('tipo_corte', $corte))
            ->toBase()->selectRaw("empresa_id, periodo, coalesce(centro_costo_id, 0) as area, clasificacion, vinculada, {$personal} as es_personal, sum(importe_sin_igv) as total, count(*) as n,
                sum(case when estado in ('Validado','Cerrado') then 1 else 0 end) as validados, sum(case when estado = 'Cerrado' then 1 else 0 end) as cerrados")
            ->groupBy('empresa_id', 'periodo', DB::raw('coalesce(centro_costo_id, 0)'), 'clasificacion', 'vinculada', DB::raw($personal))->get();

        $salida = [];
        foreach ($filas as $f) {
            $x = &$salida[$f->empresa_id][$f->periodo][(int) $f->area];
            $x ??= ['ingresos' => [0.0, 0.0], 'costos_directos' => [0.0, 0.0], 'personal' => [0.0, 0.0], 'gastos' => [0.0, 0.0], 'n' => 0, 'validados' => 0, 'cerrados' => 0];
            $linea = match (true) {
                $f->clasificacion === 'Ingreso' => 'ingresos',
                (bool) $f->es_personal => 'personal',
                $f->clasificacion === 'Costo directo' => 'costos_directos',
                default => 'gastos',
            };
            $x[$linea][0] += (float) $f->total;
            $f->vinculada && $x[$linea][1] += (float) $f->total;
            $x['n'] += (int) $f->n;
            $x['validados'] += (int) $f->validados;
            $x['cerrados'] += (int) $f->cerrados;
            unset($x);
        }

        return $salida;
    }

    /**
     * Suma las áreas de un periodo. Con $soloNoVinculadas descarta lo que es operación entre vinculadas.
     *
     * @param  array<int, array<string, mixed>>  $areas
     * @return array<string, float>
     */
    private function total(array $areas, bool $soloNoVinculadas = false): array
    {
        $t = $this->cero();
        foreach ($areas as $a) {
            foreach (['ingresos', 'costos_directos', 'personal', 'gastos'] as $l) {
                $t[$l] += ($a[$l][0] ?? 0.0) - ($soloNoVinculadas ? ($a[$l][1] ?? 0.0) : 0.0);
            }
        }
        $t['costos'] = $t['costos_directos'] + $t['gastos'];
        $t['utilidad'] = $t['ingresos'] - $t['costos'] - $t['personal'];

        return $t;
    }

    /** Utilidad de un mes para la serie: vacía si no hay datos o si falta el costo de personal. */
    private function utilidadSerie(array $areas): ?float
    {
        $t = $this->total($areas);

        return ($areas === [] || ($t['ingresos'] > 0 && $t['personal'] == 0.0)) ? null : round($t['utilidad'], 2);
    }

    /** @return array<string, float> */
    private function cero(): array
    {
        return ['ingresos' => 0.0, 'costos_directos' => 0.0, 'personal' => 0.0, 'gastos' => 0.0, 'costos' => 0.0, 'utilidad' => 0.0];
    }

    /**
     * @param  array<string, float>  $a
     * @param  array<string, float>  $b
     * @return array<string, float>
     */
    private function sumar(array $a, array $b): array
    {
        foreach ($a as $k => $v) {
            $a[$k] = $v + $b[$k];
        }

        return $a;
    }

    /**
     * @param  array<string, float>  $t
     * @return array<string, float>
     */
    private function presentar(array $t): array
    {
        return ['ingresos' => round($t['ingresos'], 2), 'costos' => round($t['costos'], 2), 'personal' => round($t['personal'], 2)];
    }

    /** @param array<string, float> $t */
    private function margen(array $t): ?float
    {
        return $t['ingresos'] > 0 ? round($t['utilidad'] / $t['ingresos'] * 100, 1) : null;
    }

    private function variacion(float $actual, float $previa): ?float
    {
        return abs($previa) < 0.005 ? null : round(($actual - $previa) / abs($previa) * 100, 1);
    }

    private function desplazar(string $periodo, int $meses): string
    {
        return Carbon::createFromFormat('Y-m-d', $periodo.'-01')->addMonthsNoOverflow($meses)->format('Y-m');
    }

    /** @param array<int, array<string, mixed>> $areas */
    private function estado(array $areas): string
    {
        $n = array_sum(array_column($areas, 'n'));
        $validados = array_sum(array_column($areas, 'validados'));
        $cerrados = array_sum(array_column($areas, 'cerrados'));

        return match (true) {
            $n === 0 => 'Sin datos',
            $cerrados === $n => 'Cerrado',
            $validados === $n => 'Revisado',
            default => 'Preliminar',
        };
    }
}

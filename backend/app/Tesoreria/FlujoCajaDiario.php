<?php

namespace App\Tesoreria;

use App\Models\Cuenta;
use App\Models\MovimientoBancario;
use App\Models\SaldoDiario;
use Carbon\Carbon;

/**
 * Flujo de caja de una cuenta en un mes, armado con los movimientos del extracto.
 * El saldo inicial y el final del extracto salen de los saldos diarios registrados; si falta alguno, el cuadre no se puede verificar (no se asume).
 */
final class FlujoCajaDiario
{
    public function calcular(Cuenta $cuenta, string $periodo): array
    {
        $ini = Carbon::createFromFormat('Y-m-d', $periodo.'-01')->startOfDay();
        $fin = $ini->copy()->endOfMonth();
        $movs = MovimientoBancario::where('cuenta_id', $cuenta->id)->whereBetween('fecha', [$ini->toDateString(), $fin->toDateString()])->orderBy('fecha')->orderBy('id')->get();

        $saldos = SaldoDiario::query()->without('cuenta')->where('cuenta_id', $cuenta->id);
        $inicial = (clone $saldos)->whereDate('fecha', '<', $ini->toDateString())->orderByDesc('fecha')->first();
        $final = (clone $saldos)->whereBetween('fecha', [$ini->toDateString(), $fin->toDateString()])->orderByDesc('fecha')->first();

        $ingresos = round($movs->where('importe', '>', 0)->sum(fn ($m) => (float) $m->importe), 2);
        $egresos = round(-$movs->where('importe', '<', 0)->sum(fn ($m) => (float) $m->importe), 2);
        $neto = round($ingresos - $egresos, 2);
        $sinCat = $movs->whereNull('categoria');
        $calculado = $inicial ? round((float) $inicial->saldo_cierre + $neto, 2) : null;
        $registrado = $final ? round((float) $final->saldo_cierre, 2) : null;
        // El cuadre solo compara si el saldo final registrado es del último día con movimientos o posterior: si no, quedan movimientos sin saldo con qué cruzar.
        $comparable = $calculado !== null && $registrado !== null && $final->fecha->toDateString() >= ($movs->last()?->fecha->toDateString() ?? $ini->toDateString());
        $diferencia = $comparable ? round($registrado - $calculado, 2) : null;

        // Todos los días desde el 1.º hasta el último con movimiento (o hasta hoy si es el mes en curso): los días sin movimiento mantienen el saldo.
        $ultimo = $movs->last()?->fecha->toDateString();
        $hasta = $ultimo;
        if ($ultimo && $ini->isSameMonth(now()) && now()->toDateString() > $ultimo) {
            $hasta = now()->toDateString();
        }
        $porDia = $movs->groupBy(fn ($m) => $m->fecha->toDateString());
        $dias = [];
        $corrido = $inicial ? (float) $inicial->saldo_cierre : null;
        $nombres = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        for ($c = $ini->copy(); $hasta && $c->toDateString() <= $hasta; $c->addDay()) {
            $f = $c->toDateString();
            $g = $porDia->get($f, collect());
            $i = round($g->where('importe', '>', 0)->sum(fn ($m) => (float) $m->importe), 2);
            $e = round(-$g->where('importe', '<', 0)->sum(fn ($m) => (float) $m->importe), 2);
            $antes = $corrido;
            $corrido = $corrido === null ? null : round($corrido + $i - $e, 2);
            $mayor = $g->sortByDesc(fn ($m) => abs((float) $m->importe))->first();
            $dias[] = ['fecha' => $f, 'dia' => $nombres[$c->dayOfWeek], 'saldo_inicial' => $antes, 'ingresos' => $i, 'egresos' => $e, 'neto' => round($i - $e, 2), 'saldo' => $corrido,
                'abonos' => $g->where('importe', '>', 0)->count(), 'movimientos' => $g->count(),
                'mayor' => $mayor && abs((float) $mayor->importe) >= 1000 ? ['concepto' => $mayor->concepto, 'importe' => round((float) $mayor->importe, 2)] : null];
        }
        $porCategoria = fn (string $signo) => $movs->filter(fn ($m) => $signo === '+' ? $m->importe > 0 : $m->importe < 0)->groupBy(fn ($m) => $m->categoria ?? 'Sin categoría')
            ->map(fn ($g, $c) => ['categoria' => $c, 'total' => round(abs($g->sum(fn ($m) => (float) $m->importe)), 2), 'movimientos' => $g->count()])->sortByDesc('total')->values()
            ->map(fn ($x) => $x + ['porcentaje' => ($t = $signo === '+' ? $ingresos : $egresos) > 0 ? round($x['total'] / $t * 100, 1) : null])->all();
        $ingCat = $porCategoria('+');
        $egrCat = $porCategoria('-');

        $estados = $movs->pluck('estado')->unique();
        $estado = $movs->isEmpty() ? 'Sin movimientos' : ($estados->count() === 1 && $estados->first() === 'Validado' ? 'Validado' : 'Registrado');
        $cuadra = $diferencia !== null && abs($diferencia) < 0.005 && $sinCat->isEmpty();

        return [
            'cuenta' => ['id' => $cuenta->id, 'nombre' => $cuenta->nombre, 'moneda' => $cuenta->moneda, 'empresa_id' => $cuenta->empresa_id],
            'periodo' => $periodo, 'estado' => $estado, 'movimientos_total' => $movs->count(),
            'saldo_inicial' => $inicial ? round((float) $inicial->saldo_cierre, 2) : null, 'saldo_inicial_fecha' => $inicial?->fecha->toDateString(),
            'ingresos' => $ingresos, 'egresos' => $egresos, 'neto' => $neto,
            'saldo_final_calculado' => $calculado, 'saldo_final_extracto' => $registrado, 'saldo_final_fecha' => $final?->fecha->toDateString(),
            'diferencia' => $diferencia,
            'cuadre' => ['verificable' => $comparable, 'cuadra' => $comparable && abs($diferencia) < 0.005, 'sin_categoria' => $sinCat->count(), 'sin_categoria_importe' => round(abs($sinCat->sum(fn ($m) => (float) $m->importe)), 2), 'puede_cerrar' => $cuadra],
            'dias' => $dias, 'ingresos_por_categoria' => $ingCat, 'egresos_por_categoria' => $egrCat,
            'resumen_texto' => $this->texto($dias, $ingCat, $egrCat, $ingresos, $movs),
            'indicadores' => $this->indicadores($dias, $egrCat, $movs, $ingresos, $egresos, $inicial ? (float) $inicial->saldo_cierre : null),
            'movimientos' => $movs->map(fn ($m) => $m->only(['id', 'fecha', 'nro_documento', 'codigo', 'concepto', 'importe', 'categoria', 'beneficiario', 'estado', 'creado_por']))->all(),
        ];
    }

    /** «¿Cómo estuvo el periodo?»: frases armadas con reglas fijas a partir de las cifras, sin interpretar nada. */
    private function texto(array $dias, array $ingCat, array $egrCat, float $ingresos, $movs): array
    {
        if (! $dias) {
            return [];
        }
        $d = fn (string $f) => Carbon::parse($f)->format('d/m');
        $m = fn (float $v) => 'S/ '.number_format($v, 2);
        $t = [];
        $conSaldo = array_values(array_filter($dias, fn ($x) => $x['saldo'] !== null));
        if ($conSaldo) {
            $alto = collect($conSaldo)->sortByDesc('saldo')->first();
            $bajo = collect($conSaldo)->sortBy('saldo')->first();
            $t[] = "El saldo más alto fue {$m($alto['saldo'])} (el {$d($alto['fecha'])}) y el más bajo {$m($bajo['saldo'])} (el {$d($bajo['fecha'])}).";
        }
        $mi = collect($dias)->sortByDesc('ingresos')->first();
        $me = collect($dias)->sortByDesc('egresos')->first();
        $mi['ingresos'] > 0 && $t[] = "El día con más ingresos fue el {$d($mi['fecha'])}: {$m($mi['ingresos'])}.";
        $me['egresos'] > 0 && $t[] = "El día con más egresos fue el {$d($me['fecha'])}: {$m($me['egresos'])}.";
        $neg = count(array_filter($dias, fn ($x) => $x['neto'] < 0));
        $t[] = $neg === 0 ? 'Ningún día tuvo flujo neto negativo.' : "$neg de ".count($dias).' días con movimiento tuvieron flujo neto negativo.';
        $banc = collect($egrCat)->firstWhere('categoria', 'Gastos bancarios');
        $banc && $t[] = "El costo bancario del mes fue {$m($banc['total'])}.";
        if ($ingCat && $ingresos > 0) {
            $t[] = "La principal fuente de ingresos fue «{$ingCat[0]['categoria']}», con el ".round($ingCat[0]['total'] / $ingresos * 100).' % de los ingresos.';
        }

        return $t;
    }

    /** Indicadores del periodo; lo que no se puede calcular (por falta de saldo inicial) queda en null, no en cero. */
    private function indicadores(array $dias, array $egrCat, $movs, float $ingresos, float $egresos, ?float $inicial): array
    {
        $con = collect($dias)->filter(fn ($d) => $d['movimientos'] > 0);
        if ($con->isEmpty()) {
            return [];
        }
        $conSaldo = collect($dias)->filter(fn ($d) => $d['saldo'] !== null);
        $alto = $conSaldo->sortByDesc('saldo')->first();
        $bajo = $conSaldo->sortBy('saldo')->first();
        $maxI = $con->sortByDesc('ingresos')->first();
        $maxE = $con->sortByDesc('egresos')->first();
        $banc = round(collect($egrCat)->filter(fn ($c) => preg_match('/bancari|comisi|ITF/i', $c['categoria']))->sum('total'), 2);
        $top4 = round($movs->where('importe', '>', 0)->sortByDesc('importe')->take(4)->sum(fn ($m) => (float) $m->importe), 2);
        $fin = $conSaldo->last()['saldo'] ?? null;

        return [
            'saldo_mas_alto' => $alto ? ['importe' => $alto['saldo'], 'fecha' => $alto['fecha']] : null,
            'saldo_mas_bajo' => $bajo ? ['importe' => $bajo['saldo'], 'fecha' => $bajo['fecha']] : null,
            'dia_mas_ingresos' => $maxI['ingresos'] > 0 ? ['importe' => $maxI['ingresos'], 'fecha' => $maxI['fecha']] : null,
            'dia_mas_egresos' => $maxE['egresos'] > 0 ? ['importe' => $maxE['egresos'], 'fecha' => $maxE['fecha']] : null,
            'dias_con_movimiento' => $con->count(), 'operaciones' => $movs->count(),
            'dias_negativos' => $con->where('neto', '<', 0)->count(), 'dias_positivos' => $con->where('neto', '>', 0)->count(),
            'costo_bancario' => ['importe' => $banc, 'porcentaje_egresos' => $egresos > 0 ? round($banc / $egresos * 100, 1) : null],
            'top4_ingresos' => ['importe' => $top4, 'porcentaje' => $ingresos > 0 ? round($top4 / $ingresos * 100, 1) : null],
            'egreso_por_sol_ingresado' => $ingresos > 0 ? round($egresos / $ingresos, 2) : null,
            'variacion_saldo' => $inicial && $fin !== null && $inicial != 0 ? round(($fin / $inicial - 1) * 100, 1) : null,
        ];
    }
}

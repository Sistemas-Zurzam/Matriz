<?php

namespace App\Tesoreria;

use App\Models\Banco;
use App\Models\CobroPago;
use App\Models\CuotaDeuda;
use App\Models\Deuda;
use App\Models\Flujo;
use App\Models\RhObligacion;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Carbon\Carbon;

/**
 * Resumen de Tesorería: tarjetas, alertas, flujo proyectado a 30/60/90 días y gráficos.
 * Cada bloque solo se calcula si el perfil puede ver sus datos. No se asume cero: lo incompleto se excluye de las sumas y se cuenta aparte.
 * Todo importe es en soles; las partidas en dólares se cuentan aparte y no se convierten.
 */
final class ResumenTesoreria
{
    public const HORIZONTES = [30, 60, 90];

    private ?int $empresa = null;

    public function __construct(private readonly CierreDeCaja $cierre, private readonly PagosObservados $pagosObservados, private readonly AjustesTesoreria $ajustes) {}

    private function q(User $u, string $modelo, string $recurso)
    {
        return Alcance::aplicar($modelo::query(), $recurso, $u)->when($this->empresa, fn ($q) => $q->where('empresa_id', $this->empresa));
    }

    private function dinero(float $v): float
    {
        return round($v, 2);
    }

    public function calcular(User $u, ?int $empresa, ?string $periodo, ?string $hoy = null): array
    {
        $this->empresa = $empresa;
        $hoy = Carbon::parse($hoy ?? now()->toDateString())->startOfDay();
        $grupo = $empresa === null;          // vista de todo el grupo: las cuentas entre vinculadas no cuentan
        $v = fn (string $r) => Permisos::puede($u, $r, 'ver');

        $liquidez = $v('bancos') ? $this->liquidez($u, $v('saldos-diarios')) : null;
        $deuda = $v('deudas') ? $this->deuda($u) : null;
        $cp = $v('cobros-pagos') ? $this->cobrosPagos($u, $grupo, $hoy) : null;
        $proy = ($liquidez && $v('cobros-pagos') && $v('deudas') && $v('rh-obligaciones')) ? $this->proyeccion($u, $liquidez['total_soles'], $grupo, $hoy) : null;

        $cajaMinima = $this->cajaMinima($proy, $empresa, $hoy);

        $capital = ($liquidez && $cp) ? $this->dinero($liquidez['total_soles'] + $cp['por_cobrar']['monto'] - $cp['por_pagar']['monto']) : null;

        return [
            'hoy' => $hoy->toDateString(), 'grupo' => $grupo,
            'tarjetas' => [
                'liquidez' => $liquidez, 'deuda' => $deuda ? $deuda['capital'] : null, 'costo_financiero' => $deuda ? $deuda['costo'] : null,
                'por_cobrar' => $cp['por_cobrar'] ?? null, 'por_pagar' => $cp['por_pagar'] ?? null,
                'capital_trabajo' => $capital, 'caja_minima' => $cajaMinima, 'cobertura' => $proy ? ['semaforo' => $proy['horizontes'][30]['semaforo'], 'saldo_minimo' => $proy['horizontes'][30]['saldo_minimo']] : null,
                'presupuesto' => null,      // se llena cuando se cargue el presupuesto 2027
            ],
            'alertas' => $this->alertas($u, $v, $cp, $liquidez, $deuda, $cajaMinima),
            'proyeccion' => $proy,
            'graficos' => $v('flujos') ? $this->graficos($u, $periodo) : null,
        ];
    }

    /**
     * Compara el saldo proyectado a 30 días con el piso de caja definido por Gerencia (por empresa o del grupo).
     * Sin piso definido o sin proyección no se calcula nada.
     *
     * @param  array<string, mixed>|null  $proy
     * @return array<string, mixed>|null
     */
    private function cajaMinima(?array $proy, ?int $empresa, Carbon $hoy): ?array
    {
        $a = $this->ajustes->todos();
        $piso = $empresa === null ? $a['caja_minima'] : ($a['caja_minima_empresas'][$empresa] ?? null);
        if ($proy === null || $piso === null || (float) $piso <= 0) {
            return null;
        }
        $corte = $hoy->copy()->addDays(30)->toDateString();
        $saldo = $proy['saldo_inicial'];
        $minimo = $saldo;
        $cruce = $saldo < $piso ? $hoy->toDateString() : null;
        foreach ($proy['movimientos'] as $m) {
            if ($m['fecha'] > $corte) {
                break;
            }
            $saldo += $m['importe'];
            $minimo = min($minimo, $saldo);
            $cruce === null && $saldo < $piso && $cruce = $m['fecha'];
        }

        return ['piso' => $this->dinero((float) $piso), 'saldo_minimo' => $this->dinero($minimo), 'cruza' => $cruce !== null, 'fecha_cruce' => $cruce, 'holgura' => $this->dinero($minimo - (float) $piso)];
    }

    /**
     * Liquidez = disponible (extracto − fondos restringidos) del último corte de Bancos y caja, como en el prototipo aprobado.
     * Una cuenta sin extracto o sin fondos restringidos no tiene disponible calculable: no se suma como cero, se cuenta aparte.
     * El último cierre de caja diario se muestra solo como referencia.
     *
     * @return array<string, mixed>|null
     */
    private function liquidez(User $u, bool $verCierre): ?array
    {
        $corte = $this->q($u, Banco::class, 'bancos')->max('fecha_corte');
        if (! $corte) {
            return null;
        }
        $filas = $this->q($u, Banco::class, 'bancos')->where('fecha_corte', $corte)->get();
        $ok = $filas->filter(fn ($b) => $b->disponible !== null);
        $cierre = $verCierre ? $this->cierre->resumen($u, $this->empresa, null) : null;

        return [
            'total_soles' => $this->dinero($ok->sum(fn ($b) => (float) $b->disponible)), 'fecha' => substr((string) $corte, 0, 10), 'cuentas' => $ok->count(), 'sin_saldo' => $filas->count() - $ok->count(),
            'cierre_diario' => $cierre && $cierre['estado'] !== 'Sin registrar' ? ['fecha' => $cierre['fecha'], 'estado' => $cierre['estado'], 'total_soles' => $cierre['total_soles']] : null,
        ];
    }

    private function deuda(User $u): array
    {
        $vig = $this->q($u, Deuda::class, 'deudas')->where(fn ($q) => $q->whereNull('estado_deuda')->orWhere('estado_deuda', '!=', 'Cancelado'))->get();
        $pen = $vig->filter(fn ($x) => $x->moneda !== 'USD');
        $conTasa = $pen->filter(fn ($x) => $x->interes_mensual !== null);

        return [
            'capital' => ['monto' => $this->dinero($pen->sum(fn ($x) => (float) $x->capital_pendiente)), 'cantidad' => $pen->count(),
                'dolares' => $this->dinero($vig->where('moneda', 'USD')->sum(fn ($x) => (float) $x->capital_pendiente))],
            'costo' => ['monto' => $this->dinero($conTasa->sum(fn ($x) => (float) $x->interes_mensual)), 'sin_tasa' => $pen->count() - $conTasa->count()],
            'filas' => $vig,
        ];
    }

    private function cobrosPagos(User $u, bool $grupo, Carbon $hoy): array
    {
        $todos = $this->q($u, CobroPago::class, 'cobros-pagos')->select(['id', 'empresa_id', 'tipo', 'contraparte', 'documento', 'saldo', 'fecha_vencimiento', 'vinculada'])->toBase()->get();
        $vinc = $grupo ? $todos->where('vinculada', true) : collect();
        $base = $grupo ? $todos->where('vinculada', false) : $todos;
        $tarj = function (string $tipo) use ($base, $vinc, $hoy) {
            $f = $base->where('tipo', $tipo);
            $hoyTxt = $hoy->toDateString();
            $venc = $f->filter(fn ($x) => $x->fecha_vencimiento && substr((string) $x->fecha_vencimiento, 0, 10) < $hoyTxt);

            return ['monto' => $this->dinero($f->sum(fn ($x) => (float) $x->saldo)), 'cantidad' => $f->count(),
                'vencido' => $this->dinero($venc->sum(fn ($x) => (float) $x->saldo)), 'vencidas' => $venc->count(),
                'sin_vencimiento' => $f->filter(fn ($x) => ! $x->fecha_vencimiento)->count(),
                'vinculadas_excluidas' => $this->dinero($vinc->where('tipo', $tipo)->sum(fn ($x) => (float) $x->saldo))];
        };

        return ['por_cobrar' => $tarj('Cobrar'), 'por_pagar' => $tarj('Pagar'), 'filas' => $base];
    }

    /** Flujo proyectado: cobros y pagos en su vencimiento, cuotas de préstamos y obligaciones laborales confirmadas. Sin ventas futuras. */
    private function proyeccion(User $u, float $inicial, bool $grupo, Carbon $hoy): array
    {
        $fin = $hoy->copy()->addDays(max(self::HORIZONTES));
        $mov = [];
        $excluidas = ['sin_fecha' => 0, 'dolares' => 0, 'cobros_vencidos' => 0];
        $agregar = function (Carbon $f, string $tipo, string $detalle, float $importe, ?int $empresa) use (&$mov, $hoy, $fin) {
            $f = $f->lt($hoy) ? $hoy->copy() : $f;      // lo ya vencido se paga de inmediato
            if ($f->lte($fin)) {
                $mov[] = ['fecha' => $f->toDateString(), 'tipo' => $tipo, 'detalle' => $detalle, 'importe' => $this->dinero($importe), 'empresa_id' => $empresa];
            }
        };

        $hoyTxt = $hoy->toDateString();
        $finTxt = $fin->toDateString();
        $cp = $this->q($u, CobroPago::class, 'cobros-pagos')->select(['id', 'empresa_id', 'tipo', 'contraparte', 'documento', 'saldo', 'fecha_vencimiento'])->when($grupo, fn ($q) => $q->where('vinculada', false))->toBase()->get();
        foreach ($cp as $x) {
            if (! $x->fecha_vencimiento) {
                $excluidas['sin_fecha']++;

                continue;
            }
            $txt = substr((string) $x->fecha_vencimiento, 0, 10);
            if ($txt > $finTxt) {
                continue;     // fuera del horizonte: no hace falta ni convertir la fecha
            }
            $f = Carbon::parse($txt)->startOfDay();
            if ($x->tipo === 'Cobrar') {
                // Un cobro vencido no se da por cobrado: es una promesa incierta y no entra a la proyección.
                $f->lt($hoy) ? $excluidas['cobros_vencidos']++ : $agregar($f, 'Cobro', "{$x->contraparte} · {$x->documento}", (float) $x->saldo, $x->empresa_id);
            } else {
                $agregar($f, 'Pago', "{$x->contraparte} · {$x->documento}", -(float) $x->saldo, $x->empresa_id);
            }
        }
        $deudas = $this->q($u, Deuda::class, 'deudas')->where(fn ($q) => $q->whereNull('estado_deuda')->orWhere('estado_deuda', '!=', 'Cancelado'))->get();
        $reales = CuotaDeuda::whereIn('deuda_id', $deudas->pluck('id'))->where('estado', '!=', 'Pagada')->get()->groupBy('deuda_id');
        foreach ($deudas as $d) {
            if ($d->moneda === 'USD') {
                $excluidas['dolares']++;

                continue;
            }
            if ($reales->has($d->id)) {      // con cronograma se usan sus cuotas reales
                foreach ($reales[$d->id] as $c) {
                    $agregar(Carbon::parse($c->fecha_vencimiento)->startOfDay(), 'Cuota', "Préstamo {$d->acreedor} · cuota {$c->numero}", -(float) $c->saldo, $d->empresa_id);
                }

                continue;
            }
            if (! $d->proximo_vencimiento || $d->cuota === null) {
                $excluidas['sin_fecha']++;

                continue;
            }
            $n = max(1, (int) ($d->cuotas_pendientes ?? 1));      // sin dato de cuotas solo se cuenta la próxima
            for ($i = 0; $i < $n; $i++) {
                $agregar(Carbon::parse($d->proximo_vencimiento)->startOfDay()->addMonthsNoOverflow($i), 'Cuota', "Préstamo {$d->acreedor}", -(float) $d->cuota, $d->empresa_id);
            }
        }
        foreach ($this->q($u, RhObligacion::class, 'rh-obligaciones')->where('base_importe', 'Confirmado')->where(fn ($q) => $q->whereNull('estado_caso')->orWhere('estado_caso', '!=', 'Atendido'))->get() as $o) {
            if (! $o->vencimiento || $o->monto === null) {
                $excluidas['sin_fecha']++;

                continue;
            }
            $agregar(Carbon::parse($o->vencimiento)->startOfDay(), 'Obligación laboral', "{$o->categoria} · {$o->caso}", -(float) $o->monto, $o->empresa_id);
        }
        usort($mov, fn ($a, $b) => [$a['fecha'], $a['importe']] <=> [$b['fecha'], $b['importe']]);

        $horizontes = [];
        foreach (self::HORIZONTES as $dias) {
            $corte = $hoy->copy()->addDays($dias)->toDateString();
            $saldo = $inicial;
            $minimo = $inicial;
            $entradas = $salidas = 0.0;
            foreach ($mov as $m) {
                if ($m['fecha'] > $corte) {
                    break;
                }
                $saldo += $m['importe'];
                $minimo = min($minimo, $saldo);
                $m['importe'] > 0 ? $entradas += $m['importe'] : $salidas -= $m['importe'];
            }
            $horizontes[$dias] = [
                'hasta' => $corte, 'entradas' => $this->dinero($entradas), 'salidas' => $this->dinero($salidas), 'saldo_final' => $this->dinero($saldo), 'saldo_minimo' => $this->dinero($minimo),
                // Descubierto: algún día el saldo baja de cero. Ajustado: el mínimo queda por debajo de un cuarto de las salidas del periodo.
                'semaforo' => $minimo < 0 ? 'Descubierto' : ($minimo < 0.25 * $salidas ? 'Ajustado' : 'Cubierto'),
            ];
        }

        return [
            'es_proyeccion' => true, 'saldo_inicial' => $this->dinero($inicial), 'horizontes' => $horizontes, 'movimientos' => array_slice($mov, 0, 300), 'excluidas' => $excluidas,
            'supuestos' => [
                'Parte del saldo total en soles del último cierre de caja.',
                'Cobros y pagos se proyectan en su fecha de vencimiento; los pagos vencidos se toman como pagados hoy.',
                'Los cobros vencidos no se proyectan (no se da por cobrado lo que ya se atrasó).',
                'Cuotas de préstamos: una por mes desde el próximo vencimiento, según las cuotas pendientes registradas.',
                'Solo obligaciones laborales con importe «Confirmado» y aún no atendidas.',
                'No incluye ventas futuras, tributos (aún sin registro), ni partidas en dólares.',
                $grupo ? 'Vista de todo el grupo: se excluyen las cuentas por cobrar y pagar entre vinculadas.' : 'Vista de una empresa: incluye sus cuentas con vinculadas.',
            ],
        ];
    }

    private function alertas(User $u, callable $v, ?array $cp, ?array $liquidez, ?array $deuda, ?array $cajaMinima = null): array
    {
        $a = [];
        $add = function (string $nivel, string $tipo, string $detalle) use (&$a) {
            $a[] = ['nivel' => $nivel, 'tipo' => $tipo, 'detalle' => $detalle];
        };
        if ($cajaMinima && $cajaMinima['cruza']) {
            $add('alta', 'Caja mínima', 'El saldo proyectado baja a S/ '.number_format($cajaMinima['saldo_minimo'], 2).' el '.$cajaMinima['fecha_cruce'].', por debajo del mínimo de S/ '.number_format($cajaMinima['piso'], 2).' en los próximos 30 días');
        }
        if ($cp) {
            $dup = $cp['filas']->groupBy(fn ($x) => $x->tipo.'|'.mb_strtolower(trim($x->contraparte)).'|'.$x->saldo.'|'.substr((string) $x->fecha_vencimiento, 0, 10))->filter(fn ($g) => $g->count() > 1);
            foreach ($dup as $g) {
                $x = $g->first();
                $add('alta', 'Posible pago duplicado', "{$x->contraparte} · S/ ".number_format((float) $x->saldo, 2).' con el mismo vencimiento en '.$g->count().' documentos ('.$g->pluck('documento')->implode(', ').')');
            }
            if ($cp['por_pagar']['vencidas']) {
                $add('alta', 'Pagos vencidos', "{$cp['por_pagar']['vencidas']} por pagar vencidos · S/ ".number_format($cp['por_pagar']['vencido'], 2));
            }
            if ($cp['por_cobrar']['vencidas']) {
                $add('media', 'Cobros vencidos', "{$cp['por_cobrar']['vencidas']} por cobrar vencidos · S/ ".number_format($cp['por_cobrar']['vencido'], 2));
            }
            $sinFecha = $cp['por_cobrar']['sin_vencimiento'] + $cp['por_pagar']['sin_vencimiento'];
            $sinFecha && $add('media', 'Datos incompletos', "$sinFecha cuentas por cobrar o pagar sin fecha de vencimiento: no entran al flujo proyectado");
        }
        if ($v('flujos')) {
            $repetidos = $this->q($u, Flujo::class, 'flujos')->where('entrada_salida', 'Salida')->where('categoria', '!=', 'Transferencias internas')->whereNotNull('detalle')->where('detalle', '!=', '')
                ->selectRaw('empresa_id, periodo, detalle, importe, count(*) as veces')->groupBy('empresa_id', 'periodo', 'detalle', 'importe')->havingRaw('count(*) > 1')->orderByDesc('importe')->limit(20)->toBase()->get();
            foreach ($repetidos as $x) {
                $add('alta', 'Posible pago duplicado', "{$x->detalle} · S/ ".number_format((float) $x->importe, 2)." registrado {$x->veces} veces en {$x->periodo}: confirmar si son pagos distintos");
            }
        }
        if ($v('movimientos-bancarios')) {
            $pend = $this->pagosObservados->listar($u, ['estado' => 'Pendiente', 'empresa_id' => $this->empresa])['tarjetas']['pendiente'];
            $pend['cantidad'] && $add('media', 'Pagos observados', "{$pend['cantidad']} pago(s) del banco sin sustento por S/ ".number_format($pend['monto'], 2));
        }
        if ($v('bancos')) {
            $corte = $this->q($u, Banco::class, 'bancos')->max('fecha_corte');
            if ($corte) {
                $dif = $this->q($u, Banco::class, 'bancos')->where('fecha_corte', $corte)->get()->filter(fn ($b) => $b->diferencia_por_conciliar !== null && (float) $b->diferencia_por_conciliar !== 0.0);
                foreach ($dif as $b) {
                    $add('media', 'Diferencia por conciliar', "{$b->banco} ····{$b->ultimos4}: S/ {$b->diferencia_por_conciliar} entre extracto y libros");
                }
            }
        }
        if ($deuda) {
            $atr = $deuda['filas']->where('estado_deuda', 'Atrasado');
            $atr->count() && $add('alta', 'Deudas atrasadas', $atr->count().' préstamo(s) atrasado(s): '.$atr->pluck('acreedor')->implode(', '));
            $deuda['costo']['sin_tasa'] && $add('media', 'Datos incompletos', "{$deuda['costo']['sin_tasa']} préstamo(s) sin tasa: su costo financiero no está en la suma");
        }
        if ($liquidez && $liquidez['sin_saldo']) {
            $add('media', 'Datos incompletos', "{$liquidez['sin_saldo']} cuenta(s) sin disponible calculable en el último corte (falta el extracto o los fondos restringidos): la liquidez está subestimada");
        }
        usort($a, fn ($x, $y) => ['alta' => 0, 'media' => 1][$x['nivel']] <=> ['alta' => 0, 'media' => 1][$y['nivel']]);

        return $a;
    }

    /** Egresos por categoría del periodo elegido y saldo de caja mensual; las transferencias internas no cuentan. */
    private function graficos(User $u, ?string $periodo): array
    {
        $f = fn () => $this->q($u, Flujo::class, 'flujos')->where('categoria', '!=', 'Transferencias internas');
        $periodos = $f()->distinct()->orderByDesc('periodo')->pluck('periodo')->all();
        $periodo = $periodo && in_array($periodo, $periodos, true) ? $periodo : ($periodos[0] ?? null);
        $egresos = $periodo ? $f()->where('periodo', $periodo)->where('entrada_salida', 'Salida')->selectRaw('categoria, sum(importe) as total')->groupBy('categoria')->orderByDesc('total')->get()
            ->map(fn ($x) => ['categoria' => $x->categoria, 'total' => $this->dinero((float) $x->total)])->all() : [];
        $mensual = $f()->selectRaw('periodo, entrada_salida, sum(importe) as total')->groupBy('periodo', 'entrada_salida')->orderByDesc('periodo')->limit(24)->get()->groupBy('periodo')
            ->map(function ($g, $p) {
                $e = (float) $g->firstWhere('entrada_salida', 'Entrada')?->total;
                $s = (float) $g->firstWhere('entrada_salida', 'Salida')?->total;

                return ['periodo' => $p, 'entradas' => $this->dinero($e), 'salidas' => $this->dinero($s), 'neto' => $this->dinero($e - $s)];
            })->sortKeys()->take(-6)->values()->all();

        return ['periodos' => $periodos, 'periodo' => $periodo, 'egresos_por_categoria' => $egresos, 'saldo_mensual' => $mensual];
    }
}

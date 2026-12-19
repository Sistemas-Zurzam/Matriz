<?php

namespace App\Tesoreria;

use App\Models\CobroPago;
use App\Models\CuotaDeuda;
use App\Models\Deuda;
use App\Models\Empresa;
use App\Models\RhObligacion;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Carbon\Carbon;

/**
 * Vencimientos del mes en una sola vista: cobros, pagos, cuotas de préstamos y obligaciones laborales.
 * Cada tipo aparece solo si el perfil puede ver sus datos. Lo vencido y aún pendiente se muestra aparte.
 */
final class CalendarioVencimientos
{
    /**
     * @return array<string, mixed>
     */
    public function mes(User $u, ?int $empresa, string $periodo, ?string $hoy = null): array
    {
        $hoy = Carbon::parse($hoy ?? now()->toDateString())->startOfDay();
        $ini = Carbon::createFromFormat('Y-m-d', $periodo.'-01')->startOfDay();
        $fin = $ini->copy()->endOfMonth();
        $q = fn (string $modelo, string $recurso) => Alcance::aplicar($modelo::query(), $recurso, $u)->when($empresa, fn ($x) => $x->where('empresa_id', $empresa));
        $nombres = Empresa::pluck('razon_social', 'id');
        $ev = [];
        $agregar = function (Carbon $f, string $tipo, string $detalle, float $importe, ?int $emp, string $moneda = 'PEN') use (&$ev, $nombres) {
            $ev[] = ['fecha' => $f->toDateString(), 'tipo' => $tipo, 'detalle' => $detalle, 'importe' => round($importe, 2), 'moneda' => $moneda, 'empresa' => $emp ? ($nombres[$emp] ?? null) : null];
        };

        if (Permisos::puede($u, 'cobros-pagos', 'ver')) {
            $actual = $hoy->between($ini, $fin);     // en el mes actual se incluye lo vencido y aún pendiente
            $desde = $actual ? '0000-01-01' : $ini->toDateString();
            foreach ($q(CobroPago::class, 'cobros-pagos')->whereNotNull('fecha_vencimiento')->where('saldo', '>', 0)->whereBetween('fecha_vencimiento', [$desde, $fin->toDateString()])
                ->select(['id', 'empresa_id', 'tipo', 'contraparte', 'documento', 'saldo', 'fecha_vencimiento'])->toBase()->get() as $x) {
                $f = Carbon::parse(substr((string) $x->fecha_vencimiento, 0, 10))->startOfDay();
                if ($f->between($ini, $fin) || ($f->lt($hoy) && $f->lt($ini) && $actual)) {
                    $agregar($f, $x->tipo === 'Cobrar' ? 'Cobro' : 'Pago', "{$x->contraparte} · {$x->documento}", (float) $x->saldo, $x->empresa_id);
                }
            }
        }
        if (Permisos::puede($u, 'deudas', 'ver')) {
            $deudas = $q(Deuda::class, 'deudas')->where(fn ($w) => $w->whereNull('estado_deuda')->orWhere('estado_deuda', '!=', 'Cancelado'))->get();
            // Con cronograma se usan sus cuotas reales; sin él, se proyecta una por mes desde el próximo vencimiento.
            $reales = CuotaDeuda::whereIn('deuda_id', $deudas->pluck('id'))->where('estado', '!=', 'Pagada')->get()->groupBy('deuda_id');
            foreach ($deudas as $d) {
                if ($reales->has($d->id)) {
                    foreach ($reales[$d->id] as $c) {
                        $f = Carbon::parse($c->fecha_vencimiento)->startOfDay();
                        $f->between($ini, $fin) && $agregar($f, 'Cuota', "Préstamo {$d->acreedor} · cuota {$c->numero}", (float) $c->saldo, $d->empresa_id, $d->moneda ?? 'PEN');
                    }

                    continue;
                }
                if (! $d->proximo_vencimiento || $d->cuota === null) {
                    continue;
                }
                $n = max(1, (int) ($d->cuotas_pendientes ?? 1));
                for ($i = 0; $i < $n; $i++) {
                    $f = Carbon::parse($d->proximo_vencimiento)->startOfDay()->addMonthsNoOverflow($i);
                    $f->between($ini, $fin) && $agregar($f, 'Cuota', "Préstamo {$d->acreedor}", (float) $d->cuota, $d->empresa_id, $d->moneda ?? 'PEN');
                }
            }
        }
        if (Permisos::puede($u, 'rh-obligaciones', 'ver')) {
            foreach ($q(RhObligacion::class, 'rh-obligaciones')->whereNotNull('vencimiento')->whereNotNull('monto')->where(fn ($w) => $w->whereNull('estado_caso')->orWhere('estado_caso', '!=', 'Atendido'))->get() as $o) {
                $f = Carbon::parse($o->vencimiento)->startOfDay();
                $f->between($ini, $fin) && $agregar($f, 'Obligación laboral', "{$o->categoria} · {$o->caso}", (float) $o->monto, $o->empresa_id);
            }
        }
        usort($ev, fn ($a, $b) => [$a['fecha'], $a['tipo']] <=> [$b['fecha'], $b['tipo']]);

        $dias = [];
        foreach ($ev as $e) {
            $d = &$dias[$e['fecha']];
            $d ??= ['fecha' => $e['fecha'], 'entradas' => 0.0, 'salidas' => 0.0, 'eventos' => []];
            $e['tipo'] === 'Cobro' ? $d['entradas'] += $e['importe'] : $d['salidas'] += $e['importe'];
            $d['eventos'][] = $e;
            unset($d);
        }
        foreach ($dias as &$d) {
            $d['entradas'] = round($d['entradas'], 2);
            $d['salidas'] = round($d['salidas'], 2);
        }
        unset($d);
        $pen = array_filter($ev, fn ($e) => $e['moneda'] === 'PEN');
        $suma = fn (string $t) => round(array_sum(array_column(array_filter($pen, fn ($e) => $e['tipo'] === $t), 'importe')), 2);

        return [
            'periodo' => $periodo, 'hoy' => $hoy->toDateString(), 'dias' => array_values($dias),
            'totales' => ['cobros' => $suma('Cobro'), 'pagos' => $suma('Pago'), 'cuotas' => $suma('Cuota'), 'obligaciones' => $suma('Obligación laboral')],
            'en_dolares' => count($ev) - count($pen),
            'nota' => 'Muestra lo pendiente según los registros cargados. Importes en soles; las cuotas en dólares se listan sin sumarse. En el mes actual se incluye lo ya vencido y aún pendiente.',
        ];
    }
}

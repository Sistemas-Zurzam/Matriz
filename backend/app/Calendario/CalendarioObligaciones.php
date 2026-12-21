<?php

namespace App\Calendario;

use App\Models\Alerta;
use App\Models\CobroPago;
use App\Models\CuotaDeuda;
use App\Models\Deuda;
use App\Models\Empresa;
use App\Models\ExpedienteLegal;
use App\Models\RhObligacion;
use App\Models\Riesgo;
use App\Models\Tributo;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Illuminate\Support\Carbon;

/**
 * Calendario corporativo de obligaciones: se arma solo a partir de los registros de cada área (tributos, cuotas, cobros y pagos,
 * obligaciones laborales, plazos legales, acciones de riesgos y planes de acción). Cada tipo aparece solo si el perfil puede ver su origen.
 * Lo vencido se escala a Procesos y control. Un importe desconocido queda vacío, nunca en cero.
 */
final class CalendarioObligaciones
{
    /** Días de anticipación con los que una obligación pasa a «con alerta». */
    public const ALERTAS = [30, 15, 7];

    public const TIPOS = ['Tributo', 'Cuota de préstamo', 'Cobro', 'Pago', 'Obligación laboral', 'Plazo legal', 'Riesgo', 'Plan de acción'];

    /** @return list<array<string, mixed>> */
    public function eventos(User $u, ?int $empresaId = null, ?string $hoy = null): array
    {
        $hoy = Carbon::parse($hoy ?? now()->toDateString())->startOfDay();
        $nombres = Empresa::pluck('razon_social', 'id');
        $q = fn (string $modelo, string $recurso) => Alcance::aplicar($modelo::query(), $recurso, $u)->when($empresaId, fn ($x) => $x->where('empresa_id', $empresaId));
        $ev = [];
        $agregar = function (mixed $fecha, string $tipo, string $obligacion, ?float $importe, ?int $emp, string $ruta, string $responsable) use (&$ev, $hoy, $nombres) {
            if (! $fecha) {
                return;
            }
            $f = Carbon::parse($fecha)->startOfDay();
            $dias = (int) $hoy->diffInDays($f, false);
            $ev[] = ['fecha' => $f->toDateString(), 'dias' => $dias, 'tipo' => $tipo, 'obligacion' => $obligacion, 'empresa' => $emp ? ($nombres[$emp] ?? null) : null,
                'importe' => $importe !== null ? round($importe, 2) : null, 'responsable' => $responsable, 'alerta' => $this->alerta($dias), 'escalado' => $dias < 0, 'ruta' => $ruta];
        };

        if (Permisos::puede($u, 'tributos', 'ver')) {
            foreach ($q(Tributo::class, 'tributos')->where('estado_declaracion', 'Pendiente')->whereNotNull('fecha_vencimiento')->with('empresa:id,razon_social')->get() as $t) {
                $saldo = (float) $t->saldo_por_pagar;
                $agregar($t->fecha_vencimiento, 'Tributo', "{$t->tributo} · {$t->periodo}", $saldo > 0 ? $saldo : null, $t->empresa_id, '/tributario?pestana=vencimientos', 'Contabilidad');
            }
        }
        if (Permisos::puede($u, 'cobros-pagos', 'ver')) {
            foreach ($q(CobroPago::class, 'cobros-pagos')->whereNotNull('fecha_vencimiento')->where('saldo', '>', 0)->get() as $c) {
                $agregar($c->fecha_vencimiento, $c->tipo === 'Cobrar' ? 'Cobro' : 'Pago', "{$c->contraparte} · {$c->documento}", (float) $c->saldo, $c->empresa_id, '/r/cobros-pagos', 'Tesorería');
            }
        }
        if (Permisos::puede($u, 'deudas', 'ver')) {
            $deudas = $q(Deuda::class, 'deudas')->where(fn ($w) => $w->whereNull('estado_deuda')->orWhere('estado_deuda', '!=', 'Cancelado'))->get();
            $reales = CuotaDeuda::whereIn('deuda_id', $deudas->pluck('id'))->where('estado', '!=', 'Pagada')->get()->groupBy('deuda_id');
            foreach ($deudas as $d) {
                if ($reales->has($d->id)) {
                    foreach ($reales[$d->id] as $c) {
                        $agregar($c->fecha_vencimiento, 'Cuota de préstamo', "Préstamo {$d->acreedor} · cuota {$c->numero}", (float) $c->saldo, $d->empresa_id, '/r/deudas', 'Tesorería');
                    }
                } elseif ($d->proximo_vencimiento) {
                    $agregar($d->proximo_vencimiento, 'Cuota de préstamo', "Préstamo {$d->acreedor}", $d->cuota !== null ? (float) $d->cuota : null, $d->empresa_id, '/r/deudas', 'Tesorería');
                }
            }
        }
        if (Permisos::puede($u, 'rh-obligaciones', 'ver')) {
            foreach ($q(RhObligacion::class, 'rh-obligaciones')->whereNotNull('vencimiento')->where(fn ($w) => $w->whereNull('estado_caso')->orWhere('estado_caso', '!=', 'Atendido'))->get() as $o) {
                $agregar($o->vencimiento, 'Obligación laboral', "{$o->categoria} · {$o->caso}", $o->monto !== null ? (float) $o->monto : null, $o->empresa_id, '/recursos-humanos?pestana=alertas', 'RR. HH.');
            }
        }
        if (Permisos::puede($u, 'legal', 'ver')) {
            foreach ($q(ExpedienteLegal::class, 'legal')->whereNotNull('plazo')->where('estado_expediente', '!=', 'Cerrado')->get() as $x) {
                $agregar($x->plazo, 'Plazo legal', "{$x->codigo_expediente} · {$x->tipo_caso}", $x->impacto !== null ? (float) $x->impacto : null, $x->empresa_id, '/legal?pestana=plazos', 'Legal');
            }
        }
        if (Permisos::puede($u, 'riesgos', 'ver')) {
            foreach ($q(Riesgo::class, 'riesgos')->whereNotNull('fecha_limite')->whereIn('estado_riesgo', ['Abierto', 'En tratamiento'])->get() as $r) {
                $agregar($r->fecha_limite, 'Riesgo', "{$r->riesgo_identificado} · acción correctiva", null, $r->empresa_id, '/procesos', 'Procesos y control');
            }
        }
        if (Permisos::puede($u, 'alertas', 'ver')) {
            foreach ($q(Alerta::class, 'alertas')->whereNotNull('fecha_limite')->where('estado', '!=', 'Cerrada')->get() as $a) {
                $agregar($a->fecha_limite, 'Plan de acción', $a->titulo, $a->importe !== null ? (float) $a->importe : null, $a->empresa_id, '/alertas', 'Procesos y control');
            }
        }
        usort($ev, fn ($a, $b) => [$a['fecha'], $a['tipo']] <=> [$b['fecha'], $b['tipo']]);

        return $ev;
    }

    public function alerta(int $dias): string
    {
        return match (true) {
            $dias < 0 => 'Vencido',
            $dias <= self::ALERTAS[2] => 'Vence en 7 días',
            $dias <= self::ALERTAS[1] => 'Vence en 15 días',
            $dias <= self::ALERTAS[0] => 'Vence en 30 días',
            default => 'Programado',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $ev
     * @return array<string, mixed>
     */
    public function totales(array $ev): array
    {
        $suma = fn (array $x) => round(array_sum(array_map(fn ($e) => (float) $e['importe'], $x)), 2);
        $vencidas = array_filter($ev, fn ($e) => $e['dias'] < 0);
        $sieteDias = array_filter($ev, fn ($e) => $e['dias'] >= 0 && $e['dias'] <= 7);
        $treintaDias = array_filter($ev, fn ($e) => $e['dias'] >= 0 && $e['dias'] <= 30);

        return [
            'vencidas' => ['cantidad' => count($vencidas), 'importe' => $suma($vencidas)],
            'siete_dias' => ['cantidad' => count($sieteDias), 'importe' => $suma($sieteDias)],
            'treinta_dias' => ['cantidad' => count($treintaDias), 'importe' => $suma($treintaDias)],
            'total' => count($ev),
        ];
    }
}

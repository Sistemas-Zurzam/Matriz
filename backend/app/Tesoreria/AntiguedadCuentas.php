<?php

namespace App\Tesoreria;

use App\Models\CobroPago;
use App\Models\User;
use App\Registros\Alcance;
use Carbon\Carbon;

/**
 * Antigüedad de cuentas por cobrar y por pagar según los días de vencido a una fecha.
 * Sin fecha de vencimiento no se puede saber: va en su propia columna, no se asume corriente.
 * En la vista de todo el grupo se excluyen las cuentas entre vinculadas.
 */
final class AntiguedadCuentas
{
    public const TRAMOS = ['corriente' => 'Corriente', 'd1_30' => '1–30 días', 'd31_60' => '31–60 días', 'd61_90' => '61–90 días', 'd90_mas' => 'Más de 90 días', 'sin_vencimiento' => 'Sin vencimiento'];

    public static function tramo(?string $vence, Carbon $hoy): string
    {
        if (! $vence) {
            return 'sin_vencimiento';
        }
        $d = (int) round((strtotime($hoy->toDateString().' UTC') - strtotime(substr($vence, 0, 10).' UTC')) / 86400);

        return match (true) {
            $d <= 0 => 'corriente', $d <= 30 => 'd1_30', $d <= 60 => 'd31_60', $d <= 90 => 'd61_90', default => 'd90_mas',
        };
    }

    public function calcular(User $u, ?int $empresa, ?string $fecha): array
    {
        $hoy = Carbon::parse($fecha ?? now()->toDateString())->startOfDay();
        $grupo = $empresa === null;
        $todos = Alcance::aplicar(CobroPago::query(), 'cobros-pagos', $u)->when($empresa, fn ($q) => $q->where('empresa_id', $empresa))->select(['id', 'tipo', 'contraparte', 'saldo', 'fecha_vencimiento', 'vinculada'])->toBase()->get();
        $base = $grupo ? $todos->where('vinculada', false) : $todos;
        $excluidas = $grupo ? $todos->where('vinculada', true) : collect();
        $vacio = fn () => array_fill_keys(array_keys(self::TRAMOS), 0.0);

        $salida = ['fecha' => $hoy->toDateString(), 'grupo' => $grupo, 'tramos' => self::TRAMOS];
        foreach (['Cobrar' => 'por_cobrar', 'Pagar' => 'por_pagar'] as $tipo => $clave) {
            $filas = $base->where('tipo', $tipo);
            $tot = $vacio();
            $por = [];
            foreach ($filas as $x) {
                $t = self::tramo($x->fecha_vencimiento, $hoy);
                $tot[$t] += (float) $x->saldo;
                $por[$x->contraparte] ??= ['contraparte' => $x->contraparte, 'total' => 0.0, 'documentos' => 0] + $vacio();
                $por[$x->contraparte][$t] += (float) $x->saldo;
                $por[$x->contraparte]['total'] += (float) $x->saldo;
                $por[$x->contraparte]['documentos']++;
            }
            $redondear = fn (array $a) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $a);
            usort($por, fn ($a, $b) => $b['total'] <=> $a['total']);
            $salida[$clave] = [
                'totales' => $redondear($tot), 'total' => round(array_sum($tot), 2), 'documentos' => $filas->count(),
                'vencido' => round($tot['d1_30'] + $tot['d31_60'] + $tot['d61_90'] + $tot['d90_mas'], 2),
                'vinculadas_excluidas' => round($excluidas->where('tipo', $tipo)->sum(fn ($x) => (float) $x->saldo), 2),
                'contrapartes' => array_map($redondear, $por),
            ];
        }

        return $salida;
    }
}

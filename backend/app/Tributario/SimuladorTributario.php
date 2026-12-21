<?php

namespace App\Tributario;

use App\Models\ReglaTributaria;
use Carbon\CarbonInterface;

/**
 * Estimación referencial de un escenario con las reglas que el Contador validó. No trae tasas propias:
 * si falta la regla de un tributo, ese tributo queda sin calcular y se indica cuál falta.
 */
final class SimuladorTributario
{
    /** @return array{ingresos: float, costos: float, utilidad: float, lineas: list<array<string, mixed>>, total: float, faltan: list<string>} */
    public function calcular(float $ingresos, float $costos, ?CarbonInterface $fecha = null): array
    {
        $fecha ??= now();
        $lineas = [];
        $faltan = [];
        $utilidad = $ingresos - $costos;

        $formulas = [
            'IGV' => ['IGV sobre ventas menos IGV sobre compras', fn (float $t) => max(0, ($ingresos - $costos) * $t)],
            'Pago a cuenta de renta' => ['Tasa sobre los ingresos del escenario', fn (float $t) => $ingresos * $t],
            'Renta anual' => ['Tasa sobre la utilidad del escenario (si es positiva)', fn (float $t) => max(0, $utilidad) * $t],
        ];

        foreach ($formulas as $aplicaA => [$base, $f]) {
            $regla = ReglaTributaria::where('aplica_a', $aplicaA)->where('validacion_contador', 'Validado')->whereNotNull('tasa')
                ->where(fn ($q) => $q->whereNull('vigente_desde')->orWhere('vigente_desde', '<=', $fecha->toDateString()))
                ->where(fn ($q) => $q->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>=', $fecha->toDateString()))
                ->orderByDesc('vigente_desde')->first();
            if (! $regla) {
                $faltan[] = $aplicaA;

                continue;
            }
            $lineas[] = ['aplica_a' => $aplicaA, 'regla' => $regla->nombre, 'tasa' => (float) $regla->tasa, 'base' => $base, 'monto' => round($f((float) $regla->tasa / 100), 2)];
        }

        return [
            'ingresos' => $ingresos, 'costos' => $costos, 'utilidad' => $utilidad, 'lineas' => $lineas,
            'total' => round(array_sum(array_column($lineas, 'monto')), 2), 'faltan' => $faltan,
        ];
    }
}

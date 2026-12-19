<?php

namespace App\Tesoreria;

use Carbon\Carbon;

/** Calcula las cuotas de un préstamo: cuota fija con interés (sistema francés) o capital en partes iguales sin interés. */
final class CronogramaDeuda
{
    /**
     * @return list<array{numero: int, fecha_vencimiento: string, capital: float, interes: float, otros: float}>
     */
    public function generar(float $capital, int $cuotas, string $primeraFecha, ?float $tcea, float $otros = 0, bool $conInteres = true): array
    {
        $inicio = Carbon::parse($primeraFecha)->startOfDay();
        // La TCEA es anual; la tasa de cada mes sale de convertirla a efectiva mensual.
        $i = ($conInteres && $tcea) ? (1 + $tcea / 100) ** (1 / 12) - 1 : 0.0;
        $fija = $i > 0 ? $capital * $i / (1 - (1 + $i) ** -$cuotas) : $capital / $cuotas;
        $saldo = $capital;
        $filas = [];
        for ($n = 1; $n <= $cuotas; $n++) {
            $interes = round($saldo * $i, 2);
            $cap = $n === $cuotas ? round($saldo, 2) : round($fija - $interes, 2);    // la última cuota deja el saldo en cero
            $saldo = round($saldo - $cap, 2);
            $filas[] = ['numero' => $n, 'fecha_vencimiento' => $inicio->copy()->addMonthsNoOverflow($n - 1)->toDateString(), 'capital' => $cap, 'interes' => $interes, 'otros' => round($otros, 2)];
        }

        return $filas;
    }
}

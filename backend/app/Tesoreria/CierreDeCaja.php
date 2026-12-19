<?php

namespace App\Tesoreria;

use App\Models\Cuenta;
use App\Models\SaldoDiario;
use App\Models\User;
use App\Registros\Alcance;

/**
 * Cierre de caja diario: saldo de cada cuenta al final del día.
 * Soles y dólares se muestran por separado (no se convierten) y una cuenta sin saldo ese día queda marcada, nunca en cero.
 */
final class CierreDeCaja
{
    /** Columna del cuadro según el tipo de saldo y la moneda. */
    public static function columna(Cuenta $c): string
    {
        if ($c->moneda === 'USD') {
            return 'dolares';
        }

        return match ($c->tipo_saldo) {
            'Efectivo' => 'efectivo', 'Pasarela' => 'pasarela', 'Página web' => 'web', default => 'banco',
        };
    }

    private function saldos(User $u, ?int $empresa)
    {
        return Alcance::aplicar(SaldoDiario::query()->without('cuenta'), 'saldos-diarios', $u)->when($empresa, fn ($q) => $q->where('empresa_id', $empresa));
    }

    private function cuentas(User $u, ?int $empresa)
    {
        return Alcance::aplicar(Cuenta::query(), 'cuentas', $u)->when($empresa, fn ($q) => $q->where('empresa_id', $empresa));
    }

    /** @return string[] fechas con saldos, de la más reciente a la más antigua */
    public function fechas(User $u, ?int $empresa): array
    {
        return $this->saldos($u, $empresa)->distinct()->orderByDesc('fecha')->limit(90)->pluck('fecha')
            ->map(fn ($f) => substr((string) $f, 0, 10))->all();
    }

    public function resumen(User $u, ?int $empresa, ?string $fecha): array
    {
        $fechas = $this->fechas($u, $empresa);
        $fecha ??= $fechas[0] ?? now()->toDateString();
        $anterior = collect($fechas)->first(fn ($f) => $f < $fecha)
            ?? $this->saldos($u, $empresa)->where('fecha', '<', $fecha)->max('fecha');
        $anterior = $anterior ? substr((string) $anterior, 0, 10) : null;

        $del = $this->saldos($u, $empresa)->whereDate('fecha', $fecha)->get()->keyBy('cuenta_id');
        $prev = $anterior ? $this->saldos($u, $empresa)->whereDate('fecha', $anterior)->get()->keyBy('cuenta_id') : collect();

        // Activas, más las inactivas que sí tienen saldo ese día.
        $cuentas = $this->cuentas($u, $empresa)->with('empresa:id,razon_social,nombre_comercial')
            ->where(fn ($q) => $q->where('activa', true)->orWhereIn('id', $del->keys()))
            ->orderBy('empresa_id')->orderBy('tipo_saldo')->orderBy('nombre')->get();

        $filas = [];
        $totales = ['banco' => 0.0, 'dolares' => 0.0, 'efectivo' => 0.0, 'pasarela' => 0.0, 'web' => 0.0];
        $sinSaldo = [];
        $variacion = 0.0;
        $variacionCompleta = $anterior !== null;
        foreach ($cuentas as $c) {
            $s = $del->get($c->id);
            $p = $prev->get($c->id);
            $col = self::columna($c);
            $var = ($s && $p) ? round((float) $s->saldo_cierre - (float) $p->saldo_cierre, 2) : null;
            if ($s) {
                $totales[$col] += (float) $s->saldo_cierre;
            } else {
                $sinSaldo[] = ['cuenta_id' => $c->id, 'nombre' => $c->nombre];
            }
            if ($c->moneda === 'PEN') {
                $var === null ? $variacionCompleta = false : $variacion += $var;
            }
            $filas[] = [
                'cuenta_id' => $c->id, 'cuenta' => $c->nombre, 'entidad' => $c->entidad, 'moneda' => $c->moneda, 'tipo_saldo' => $c->tipo_saldo,
                'activa' => $c->activa, 'empresa_id' => $c->empresa_id, 'empresa' => $c->empresa?->nombre_comercial ?: $c->empresa?->razon_social,
                'columna' => $col, 'saldo_id' => $s?->id, 'saldo' => $s ? round((float) $s->saldo_cierre, 2) : null,
                'estado' => $s?->estado, 'variacion' => $var, 'anterior' => $p ? round((float) $p->saldo_cierre, 2) : null,
                'creado_por' => $s?->creado_por,
            ];
        }
        $soles = round($totales['banco'] + $totales['efectivo'] + $totales['pasarela'] + $totales['web'], 2);
        $registradas = $del->count();
        $validadas = $del->where('estado', 'Validado')->count();
        $orden = ['Registrado', 'En revisión', 'Aprobado', 'Validado', 'Cerrado'];
        $estado = match (true) {
            $registradas === 0 => 'Sin registrar',
            $sinSaldo !== [] => 'Incompleto',
            $del->contains('estado', 'Observado') => 'Observado',
            default => $orden[min(array_map(fn ($e) => max(0, array_search($e, $orden, true)), $del->pluck('estado')->all()))],
        };

        return [
            'fecha' => $fecha, 'fecha_anterior' => $anterior, 'fechas' => $fechas, 'estado' => $estado,
            'total_soles' => $soles, 'total_dolares' => round($totales['dolares'], 2),
            'totales' => array_map(fn ($v) => round($v, 2), $totales),
            'variacion' => $anterior ? round($variacion, 2) : null, 'variacion_completa' => $variacionCompleta,
            'sin_saldo' => $sinSaldo, 'por_validar' => $registradas - $validadas, 'cuentas' => $filas,
            'serie' => $this->serie($u, $empresa),
        ];
    }

    /** Total en soles por día de cierre (últimos 30 días con registro, del más antiguo al más reciente). */
    private function serie(User $u, ?int $empresa): array
    {
        $porFecha = $this->saldos($u, $empresa)
            ->whereIn('cuenta_id', Cuenta::query()->where('moneda', 'PEN')->select('id'))
            ->selectRaw('fecha as f, sum(saldo_cierre) as total, count(*) as n')
            ->groupBy('fecha')->orderByDesc('fecha')->limit(30)->get();

        return $porFecha->reverse()->map(fn ($x) => ['fecha' => substr((string) $x->f, 0, 10), 'total' => round((float) $x->total, 2), 'cuentas' => (int) $x->n])->values()->all();
    }
}

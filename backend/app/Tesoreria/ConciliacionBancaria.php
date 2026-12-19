<?php

namespace App\Tesoreria;

use App\Models\Banco;
use App\Models\Cuenta;
use App\Models\PartidaConciliacion;
use App\Models\SaldoDiario;
use App\Models\User;
use App\Registros\Alcance;

/**
 * Conciliación por cuenta a una fecha: saldo del extracto (cierre de caja) frente al saldo en libros (registro de Bancos).
 * La diferencia debe quedar explicada por partidas pendientes; lo que no se explica se muestra tal cual. Sin uno de los dos saldos no se concilia.
 */
final class ConciliacionBancaria
{
    public function calcular(User $u, ?int $empresa, string $fecha): array
    {
        $cuentas = Alcance::aplicar(Cuenta::query()->with('empresa:id,razon_social'), 'cuentas', $u)->when($empresa, fn ($q) => $q->where('empresa_id', $empresa))
            ->where('activa', true)->whereIn('tipo_saldo', ['Banco'])->orderBy('empresa_id')->orderBy('nombre')->get();
        $filas = [];
        foreach ($cuentas as $c) {
            $ext = SaldoDiario::query()->without('cuenta')->where('cuenta_id', $c->id)->whereDate('fecha', '<=', $fecha)->orderByDesc('fecha')->first();
            $lib = Banco::where('empresa_id', $c->empresa_id)->where('banco', $c->entidad ?? $c->nombre)->when($c->ultimos4, fn ($q) => $q->where('ultimos4', $c->ultimos4))
                ->where('moneda', $c->moneda)->whereDate('fecha_corte', '<=', $fecha)->whereNotNull('saldo_libros')->orderByDesc('fecha_corte')->first();
            $partidas = PartidaConciliacion::where('cuenta_id', $c->id)->whereDate('fecha', '<=', $fecha)
                ->where(fn ($q) => $q->where('estado_partida', 'Pendiente')->orWhereDate('fecha_conciliada', '>', $fecha))->orderBy('fecha')->get();
            $extracto = $ext ? round((float) $ext->saldo_cierre, 2) : null;
            $libros = $lib ? round((float) $lib->saldo_libros, 2) : null;
            $dif = $extracto !== null && $libros !== null ? round($extracto - $libros, 2) : null;
            $explicado = round($partidas->sum(fn ($p) => $p->efecto), 2);
            $sinExplicar = $dif === null ? null : round($dif - $explicado, 2);
            $filas[] = [
                'cuenta_id' => $c->id, 'cuenta' => $c->nombre, 'empresa_id' => $c->empresa_id, 'empresa' => $c->empresa?->razon_social, 'moneda' => $c->moneda,
                'saldo_extracto' => $extracto, 'fecha_extracto' => $ext?->fecha->toDateString(), 'saldo_libros' => $libros, 'fecha_libros' => $lib ? substr((string) $lib->fecha_corte, 0, 10) : null,
                'diferencia' => $dif, 'partidas_pendientes' => $explicado, 'sin_explicar' => $sinExplicar,
                'estado' => $dif === null ? 'Sin datos' : (abs($sinExplicar) < 0.005 ? 'Conciliada' : 'Con diferencia'),
                'partidas' => $partidas->map(fn ($p) => ['id' => $p->id, 'fecha' => $p->fecha->toDateString(), 'tipo' => $p->tipo, 'concepto' => $p->concepto, 'importe' => (float) $p->importe, 'efecto' => round($p->efecto, 2), 'estado_partida' => $p->estado_partida])->all(),
            ];
        }
        $cuenta = fn (string $e) => count(array_filter($filas, fn ($f) => $f['estado'] === $e));

        return ['fecha' => $fecha, 'cuentas' => $filas, 'resumen' => ['conciliadas' => $cuenta('Conciliada'), 'con_diferencia' => $cuenta('Con diferencia'), 'sin_datos' => $cuenta('Sin datos')],
            'tipos' => array_map(fn ($s) => $s > 0 ? 'Aumenta la diferencia (extracto − libros)' : 'Reduce la diferencia (extracto − libros)', PartidaConciliacion::TIPOS)];
    }
}

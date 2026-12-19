<?php

namespace App\Ntv;

use Illuminate\Support\Collection;

/**
 * Indicadores comerciales calculados sobre la conciliación de NTV.
 * Son provisionales mientras pocas NTV estén conciliadas: bajo ese mínimo se muestran como no confiables.
 */
final class IndicadoresNtv
{
    public const MINIMO_CONFIABLE = 60.0;

    /**
     * @param  Collection<int, array<string, mixed>>  $ntvs  filas de ConciliadorNtv::evaluar()['ntvs']
     * @return array<string, mixed>
     */
    public function calcular(Collection $ntvs): array
    {
        $vigentes = $ntvs->where('anulada', false);
        $n = $vigentes->count();
        $registrada = round($vigentes->sum('total'), 2);
        $cobrada = round($vigentes->sum('cobros'), 2);
        $entregadas = $vigentes->where('entregado', true);
        $entregada = round($entregadas->sum('total'), 2);
        $costoLogistico = round($entregadas->sum('costo_logistico'), 2);
        $conciliadas = $vigentes->where('estado', 'Conciliada');
        $cobradoConciliado = round($conciliadas->sum('cobros'), 2);
        $pctNtv = $n > 0 ? round($conciliadas->count() / $n * 100, 1) : null;

        return [
            'confiable' => $pctNtv !== null && $pctNtv >= self::MINIMO_CONFIABLE,
            'minimo_confiable' => self::MINIMO_CONFIABLE,
            'ntv_vigentes' => $n,
            'ntv_conciliadas_pct' => $pctNtv,
            'venta_registrada' => $registrada,
            'venta_cobrada' => $cobrada,
            'venta_entregada' => $entregada,
            'cobros_conciliados_pct' => $cobrada > 0 ? round($cobradoConciliado / $cobrada * 100, 1) : null,
            'ticket_promedio' => $n > 0 ? round($registrada / $n, 2) : null,
            'costo_logistico_por_pedido' => $entregadas->count() > 0 ? round($costoLogistico / $entregadas->count(), 2) : null,
            'cobrado_neto_logistica' => round($cobrada - $costoLogistico - $vigentes->sum('devuelto'), 2),
            'nota_neto' => 'Cobrado menos costo de distribución y devoluciones. No incluye el costo del producto: no es la utilidad contable.',
        ];
    }
}

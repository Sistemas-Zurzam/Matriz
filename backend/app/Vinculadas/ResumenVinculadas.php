<?php

namespace App\Vinculadas;

use App\Models\CotizacionVinculada;
use App\Models\OperacionVinculada;
use App\Models\TransferenciaInterna;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;

/**
 * Resumen de operaciones entre empresas del grupo: lo facturado, el costo real, el margen y los hallazgos
 * (sin contrato, sin evidencia, sin comprobante, diferencias entre ambas empresas). No asume precios de mercado.
 */
final class ResumenVinculadas
{
    /** @return array<string, mixed> */
    public function generar(User $u, int $anio, ?string $mes = null): array
    {
        $ops = Alcance::aplicar(OperacionVinculada::query(), 'operaciones-vinculadas', $u)->with(['empresaOrigen:id,razon_social', 'empresaDestino:id,razon_social'])
            ->where('periodo', 'like', $anio.'-%')->when($mes, fn ($q) => $q->where('periodo', $anio.'-'.$mes))->get();

        $cotizaciones = CotizacionVinculada::all()->keyBy(fn ($c) => $c->empresa_origen_id.'|'.$c->empresa_destino_id.'|'.$c->servicio);

        $grupos = $ops->groupBy(fn ($o) => $o->empresa_origen_id.'|'.$o->empresa_destino_id.'|'.$o->servicio)->map(function ($g, $clave) use ($cotizaciones) {
            $primera = $g->first();
            $base = (float) $g->sum('base_imponible');
            $costo = (float) $g->sum('costo_real');
            $cot = $cotizaciones->get($clave);
            $sinCosto = $g->whereNull('costo_real')->count();
            $dif = $g->filter(fn ($o) => $o->importe_registrado_receptora !== null)->sum(fn ($o) => abs((float) $o->importe_registrado_receptora - (float) $o->base_imponible));

            return [
                'clave' => $clave, 'origen_id' => $primera->empresa_origen_id, 'destino_id' => $primera->empresa_destino_id,
                'prestadora' => $primera->empresaOrigen?->razon_social ?? '—', 'receptora' => $primera->empresaDestino?->razon_social ?? '—', 'servicio' => $primera->servicio,
                'operaciones' => $g->count(), 'base' => round($base, 2), 'costo' => round($costo, 2), 'sin_costo' => $sinCosto,
                'margen' => $sinCosto === 0 ? round($base - $costo, 2) : null,
                'cotizacion' => $cot ? (float) $cot->monto : null,
                'diferencia' => round($dif, 2),
                'pendiente' => round($g->where('estado_pago', '!=', 'Pagado')->sum(fn ($o) => (float) $o->total), 2),
                'hallazgos' => array_values(array_filter([
                    $g->whereNull('contrato')->count() ? 'sin contrato' : null,
                    $g->filter(fn ($o) => blank($o->sustento_servicio))->count() ? 'sin evidencia' : null,
                    $g->filter(fn ($o) => blank($o->comprobante))->count() ? 'sin comprobante' : null,
                    $dif > 1 ? 'diferencia entre empresas' : null,
                    ($sinCosto === 0 && $costo > $base) ? 'se factura bajo el costo' : null,
                ])),
            ];
        })->values();

        return [
            'anio' => $anio, 'mes' => $mes,
            'estado' => $ops->isNotEmpty() && $ops->every(fn ($o) => $o->esValidado()) ? 'Validado' : 'Preliminar',
            'totales' => [
                'facturado' => round($ops->sum('base_imponible'), 2),
                'sin_contrato' => $ops->whereNull('contrato')->count(),
                'sin_evidencia' => $ops->filter(fn ($o) => blank($o->sustento_servicio))->count(),
                'sin_comprobante' => $ops->filter(fn ($o) => blank($o->comprobante))->count(),
                'diferencias' => round($grupos->sum('diferencia'), 2),
                'pendiente' => round($grupos->sum('pendiente'), 2),
            ],
            'grupos' => $grupos->sortByDesc('base')->values()->all(),
            'sin_movimiento' => $this->sinMovimiento($u, $ops),
        ];
    }

    /**
     * Facturas pagadas cuyo comprobante no aparece en las transferencias internas de Tesorería.
     *
     * @return array{cantidad: int}|null
     */
    private function sinMovimiento(User $u, $ops): ?array
    {
        if (! Permisos::puede($u, 'transferencias-internas', 'ver')) {
            return null;
        }
        $documentos = Alcance::aplicar(TransferenciaInterna::query(), 'transferencias-internas', $u)->whereNotNull('documento')->pluck('documento')->all();
        if ($documentos === []) {
            return null;
        }

        return ['cantidad' => $ops->filter(fn ($o) => $o->estado_pago === 'Pagado' && filled($o->comprobante) && ! in_array($o->comprobante, $documentos, true))->count()];
    }
}

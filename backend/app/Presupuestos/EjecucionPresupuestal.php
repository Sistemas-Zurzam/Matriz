<?php

namespace App\Presupuestos;

use App\Models\ContabResultado;
use App\Models\Presupuesto;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Illuminate\Support\Collection;

/**
 * Presupuesto frente a ejecución, mes a mes. Lo ejecutado sale del registro de resultados (sin proyecciones).
 * Un mes sin presupuesto o sin ejecución queda vacío: nunca se asume cero.
 */
final class EjecucionPresupuestal
{
    /** @return array<string, mixed> */
    public function generar(User $u, int $anio, ?int $empresaId = null): array
    {
        $presupuestos = Alcance::aplicar(Presupuesto::query(), 'presupuestos', $u)->where('periodo', 'like', $anio.'-%')
            ->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))->get()->groupBy('periodo');

        $verResultados = Permisos::puede($u, 'contab-resultados', 'ver');
        $reales = $verResultados ? $this->reales($u, $anio, $empresaId) : collect();

        $meses = [];
        for ($m = 1; $m <= 12; $m++) {
            $p = sprintf('%d-%02d', $anio, $m);
            $pre = $presupuestos->get($p);
            $real = $reales->get($p);
            $ingresoPre = $pre?->sum('ingresos_presupuestados');
            $gastoPre = $pre && $pre->every(fn ($x) => $x->costos_presupuestados !== null && $x->gastos_presupuestados !== null) ? $pre->sum(fn ($x) => (float) $x->costos_presupuestados + (float) $x->gastos_presupuestados) : null;
            $gastoReal = $real ? $real['costos'] + $real['gastos'] : null;
            $meses[] = [
                'periodo' => $p,
                'ingreso_presupuestado' => $ingresoPre !== null ? round((float) $ingresoPre, 2) : null,
                'ingreso_real' => $real ? round($real['ingresos'], 2) : null,
                'gasto_presupuestado' => $gastoPre !== null ? round($gastoPre, 2) : null,
                'gasto_real' => $gastoReal !== null ? round($gastoReal, 2) : null,
                'desviacion_gasto' => ($gastoPre && $gastoReal !== null) ? round($gastoReal / $gastoPre - 1, 4) : null,
                'desviacion_ingreso' => ($ingresoPre && $real) ? round($real['ingresos'] / $ingresoPre - 1, 4) : null,
            ];
        }

        return ['anio' => $anio, 'meses' => $meses, 'ejecucion_visible' => $verResultados];
    }

    /** @return Collection<string, array{ingresos: float, costos: float, gastos: float}> */
    private function reales(User $u, int $anio, ?int $empresaId)
    {
        $filas = Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)->where('periodo', 'like', $anio.'-%')
            ->where(fn ($q) => $q->whereNull('tipo_corte')->orWhere('tipo_corte', '!=', 'Proyección'))
            ->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))
            ->when(! $empresaId, fn ($q) => $q->where('vinculada', false))
            ->toBase()->selectRaw('periodo, clasificacion, sum(importe_sin_igv) as total')->groupBy('periodo', 'clasificacion')->get();

        return $filas->groupBy('periodo')->map(fn ($g) => [
            'ingresos' => (float) $g->where('clasificacion', 'Ingreso')->sum('total'),
            'costos' => (float) $g->where('clasificacion', 'Costo directo')->sum('total'),
            'gastos' => (float) $g->where('clasificacion', 'Gasto operativo')->sum('total'),
        ]);
    }
}

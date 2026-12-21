<?php

namespace App\Presupuestos;

use App\Models\ContabResultado;
use App\Models\Dotacion;
use App\Models\ReglaTributaria;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;

/**
 * Proyección de un escenario sobre el último mes con resultados. Solo usa datos registrados y parámetros que indica quien simula:
 * si no hay regla de renta validada no estima el impuesto, y sin tasa de préstamo no calcula intereses.
 */
final class SimuladorFinanciero
{
    /**
     * @param  array{ventas?: float, costos?: float, gastos?: float, personas?: int, regularizacion?: float, prestamo?: float, tasa_prestamo?: ?float, maquinaria?: float}  $e
     * @return array<string, mixed>
     */
    public function simular(User $u, array $e, ?int $empresaId = null, ?string $periodo = null): array
    {
        $periodo ??= $this->ultimoPeriodo($u, $empresaId);
        if ($periodo === null) {
            return ['periodo' => null, 'sin_datos' => true];
        }
        $base = $this->base($u, $periodo, $empresaId);
        $costoPersona = Permisos::puede($u, 'dotacion', 'ver') ? $this->costoPorPersona($u, $periodo, $empresaId) : null;
        $tasaRenta = ReglaTributaria::where('aplica_a', 'Renta anual')->where('validacion_contador', 'Validado')->whereNotNull('tasa')
            ->where(fn ($q) => $q->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>=', now()->toDateString()))->orderByDesc('vigente_desde')->value('tasa');

        $personas = (int) ($e['personas'] ?? 0);
        $prestamo = (float) ($e['prestamo'] ?? 0);
        $tasaPrestamo = $e['tasa_prestamo'] ?? null;
        $avisos = [];
        if ($personas > 0 && $costoPersona === null) {
            $avisos[] = 'No hay un costo por persona completo en Dotación para este mes: las contrataciones no se valoran.';
        }
        if ($prestamo > 0 && $tasaPrestamo === null) {
            $avisos[] = 'No indicó la tasa anual del préstamo: no se calculan intereses.';
        }
        if ($tasaRenta === null) {
            $avisos[] = 'No hay una regla de renta validada por el Contador: no se estima el impuesto y la utilidad neta queda antes de impuestos.';
        }

        $esc = $this->calcular($base, [
            'ventas' => (float) ($e['ventas'] ?? 0) / 100, 'costos' => (float) ($e['costos'] ?? 0) / 100, 'gastos' => (float) ($e['gastos'] ?? 0) / 100,
            'extra_personal' => $personas * (float) $costoPersona, 'intereses' => ($tasaPrestamo !== null ? $prestamo * (float) $tasaPrestamo / 100 / 12 : 0.0),
        ], $tasaRenta !== null ? (float) $tasaRenta / 100 : null);
        $ref = $this->calcular($base, ['ventas' => 0, 'costos' => 0, 'gastos' => 0, 'extra_personal' => 0, 'intereses' => 0], $tasaRenta !== null ? (float) $tasaRenta / 100 : null);

        $filas = [];
        foreach (['ingresos' => 'Ventas mensuales', 'utilidad_antes' => 'Utilidad antes de impuestos', 'impuesto' => 'Impuesto a la renta estimado', 'utilidad_neta' => 'Utilidad neta mensual', 'costo_laboral' => 'Costo laboral adicional mensual', 'equilibrio' => 'Punto de equilibrio mensual'] as $k => $texto) {
            $filas[] = ['clave' => $k, 'texto' => $texto, 'base' => $ref[$k], 'escenario' => $esc[$k], 'variacion' => ($ref[$k] !== null && $esc[$k] !== null) ? round($esc[$k] - $ref[$k], 2) : null];
        }

        return [
            'periodo' => $periodo, 'sin_datos' => false, 'filas' => $filas, 'avisos' => $avisos,
            'salida_unica' => round((float) ($e['regularizacion'] ?? 0) + (float) ($e['maquinaria'] ?? 0), 2),
            'nuevo_endeudamiento' => round($prestamo, 2), 'costo_por_persona' => $costoPersona,
        ];
    }

    /**
     * @param  array<string, float>  $b
     * @param  array<string, float>  $p
     * @return array<string, float|null>
     */
    private function calcular(array $b, array $p, ?float $tasaRenta): array
    {
        $ing = $b['ingresos'] * (1 + $p['ventas']);
        $cd = $b['costos'] * (1 + $p['ventas']) * (1 + $p['costos']);
        $go = $b['gastos'] * (1 + $p['gastos']) + $p['extra_personal'];
        $antes = $ing - $cd - $go - $b['financieros'] - $p['intereses'] + $b['otros'];
        $impuesto = $tasaRenta !== null ? max(0, $antes) * $tasaRenta : null;
        $margenVariable = $ing > 0 ? 1 - $cd / $ing : null;

        return [
            'ingresos' => round($ing, 2), 'utilidad_antes' => round($antes, 2), 'impuesto' => $impuesto !== null ? round($impuesto, 2) : null,
            'utilidad_neta' => round($antes - ($impuesto ?? 0), 2), 'costo_laboral' => round($p['extra_personal'], 2),
            'equilibrio' => ($margenVariable !== null && $margenVariable > 0) ? round(($go + $b['financieros'] + $p['intereses']) / $margenVariable, 2) : null,
        ];
    }

    private function ultimoPeriodo(User $u, ?int $empresaId): ?string
    {
        return Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))
            ->where(fn ($q) => $q->whereNull('tipo_corte')->orWhere('tipo_corte', '!=', 'Proyección'))->max('periodo');
    }

    /** @return array<string, float> */
    private function base(User $u, string $periodo, ?int $empresaId): array
    {
        $g = Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)->where('periodo', $periodo)
            ->where(fn ($q) => $q->whereNull('tipo_corte')->orWhere('tipo_corte', '!=', 'Proyección'))
            ->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))->when(! $empresaId, fn ($q) => $q->where('vinculada', false))
            ->toBase()->selectRaw('clasificacion, sum(importe_sin_igv) as total')->groupBy('clasificacion')->pluck('total', 'clasificacion');

        return [
            'ingresos' => (float) ($g['Ingreso'] ?? 0), 'costos' => (float) ($g['Costo directo'] ?? 0), 'gastos' => (float) ($g['Gasto operativo'] ?? 0),
            'financieros' => (float) ($g['Gasto financiero'] ?? 0), 'otros' => (float) ($g['Otros ingresos'] ?? 0) - (float) ($g['Otros gastos'] ?? 0),
        ];
    }

    private function costoPorPersona(User $u, string $periodo, ?int $empresaId): ?float
    {
        $filas = Alcance::aplicar(Dotacion::query(), 'dotacion', $u)->where('periodo', $periodo)->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))->get();
        if ($filas->isEmpty() || $filas->contains(fn ($f) => $f->costo_total === null)) {
            return null;
        }
        $personas = $filas->sum('personas');

        return $personas > 0 ? round($filas->sum(fn ($f) => (float) $f->costo_total) / $personas, 2) : null;
    }
}

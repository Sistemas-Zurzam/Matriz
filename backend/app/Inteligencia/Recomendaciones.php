<?php

namespace App\Inteligencia;

use App\Calendario\CalendarioObligaciones;
use App\Models\Alerta;
use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\OperacionVinculada;
use App\Models\Presupuesto;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;
use App\Tesoreria\ResumenTesoreria;
use Illuminate\Support\Carbon;

/**
 * Centro de inteligencia gerencial: reglas simples sobre los datos ya registrados. Propone, nunca ejecuta: cada hallazgo indica
 * los datos que lo sustentan, la acción sugerida, el responsable propuesto y si requiere validación profesional.
 * Los umbrales son criterios de gestión (no normas ni tasas): se muestran en el texto de cada hallazgo. Lo que no se puede
 * calcular por falta de datos no se asume cero: simplemente no genera hallazgo.
 */
final class Recomendaciones
{
    public const PRIORIDADES = ['Crítica', 'Alta', 'Media', 'Baja'];

    /** Alza de un gasto entre dos meses seguidos, y monto mínimo del mes anterior, para avisar. */
    public const ALZA_GASTO = 0.30;

    public const GASTO_MINIMO = 1000.0;

    /** Desviación del gasto real frente al presupuesto. */
    public const DESVIACION_PRESUPUESTO = 0.10;

    public const MESES_PERDIDA = 3;

    public const DIAS_FICHA = 90;

    public function __construct(private readonly ResumenTesoreria $tesoreria, private readonly CalendarioObligaciones $calendario) {}

    public static function autorizado(User $u): bool
    {
        return Permisos::puede($u, 'alertas', 'validar');
    }

    /**
     * @return array{hallazgos: list<array<string, mixed>>, resumen: array<string, mixed>}
     */
    public function generar(User $u, ?int $empresaId = null, ?string $hoy = null): array
    {
        $hoy = Carbon::parse($hoy ?? now()->toDateString())->startOfDay();
        $empresas = Alcance::aplicar(Empresa::query(), 'empresas', $u)->when($empresaId, fn ($q) => $q->where('id', $empresaId))->get();
        $nombre = fn (Empresa $e) => $e->nombre_comercial ?: $e->razon_social;
        $h = [];
        $add = function (string $prio, string $clave, string $problema, string $datos, ?Empresa $e, ?float $impacto, string $accion, string $responsable, string $validacion) use (&$h, $nombre) {
            $h[] = ['prioridad' => $prio, 'clave' => $clave.($e ? ':'.$e->id : ''), 'problema' => $problema, 'datos' => $datos, 'empresa_id' => $e?->id, 'empresa' => $e ? $nombre($e) : 'Grupo',
                'impacto' => $impacto !== null ? round($impacto, 2) : null, 'accion' => $accion, 'responsable' => $responsable, 'validacion' => $validacion];
        };

        if (Permisos::puede($u, 'contab-resultados', 'ver')) {
            foreach ($empresas as $e) {
                $this->reglasResultados($u, $e, $add);
            }
            $sin = Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))
                ->where('clasificacion', '!=', 'Ingreso')->whereNull('sustento')->whereNull('sustento_archivo');
            if (($n = (clone $sin)->count()) > 0) {
                $add('Alta', 'gastos-sin-sustento', 'Gastos sin comprobante o sustento', "$n registros de resultados sin referencia ni archivo de sustento", null, (float) (clone $sin)->sum('importe_sin_igv'),
                    'Solicitar el sustento a cada responsable. Lo que no se sustente puede no ser deducible: validarlo con el Contador.', 'Contabilidad', 'Contador principal');
            }
        }

        if (Permisos::puede($u, 'presupuestos', 'ver') && Permisos::puede($u, 'contab-resultados', 'ver')) {
            foreach ($empresas as $e) {
                $this->reglaPresupuesto($u, $e, $add);
            }
        }

        $this->reglasTesoreria($u, $empresaId, $hoy, $add);

        $prox = array_filter($this->calendario->eventos($u, $empresaId, $hoy->toDateString()), fn ($ev) => $ev['dias'] >= 0 && $ev['dias'] <= 7 && ($ev['importe'] ?? 0) > 0 && in_array($ev['tipo'], ['Tributo', 'Cuota de préstamo', 'Pago'], true));
        if ($prox) {
            $add('Alta', 'vencen-7-dias', 'Obligaciones que vencen en 7 días', count($prox).' obligaciones de pago con vencimiento en la próxima semana', null, array_sum(array_column($prox, 'importe')),
                'Confirmar fondos disponibles y programar los pagos.', 'Tesorería', 'No requiere');
        }

        if (Permisos::puede($u, 'operaciones-vinculadas', 'ver')) {
            $ov = Alcance::aplicar(OperacionVinculada::query(), 'operaciones-vinculadas', $u)->when($empresaId, fn ($q) => $q->where(fn ($w) => $w->where('empresa_origen_id', $empresaId)->orWhere('empresa_destino_id', $empresaId)));
            $sc = (clone $ov)->where(fn ($w) => $w->whereNull('contrato')->orWhere('contrato', ''));
            $se = (clone $ov)->where(fn ($w) => $w->whereNull('sustento_servicio')->orWhere('sustento_servicio', ''));
            ($n = (clone $sc)->count()) && $add('Alta', 'vinculadas-sin-contrato', 'Operaciones vinculadas sin contrato', "$n operaciones entre empresas del grupo sin contrato registrado", null, (float) $sc->sum('base_imponible'),
                'Formalizar los contratos de servicios entre empresas.', 'Legal', 'Contador principal y abogado');
            ($n = (clone $se)->count()) && $add('Alta', 'vinculadas-sin-evidencia', 'Operaciones vinculadas sin evidencia de la prestación', "$n operaciones sin sustento del servicio", null, (float) $se->sum('base_imponible'),
                'Reunir la evidencia de la prestación del servicio.', 'Contabilidad', 'Contador principal');
        }

        foreach ($empresas as $e) {
            $rev = $e->fecha_ultima_revision;
            if ($rev && (int) Carbon::parse($rev)->diffInDays($hoy) > self::DIAS_FICHA) {
                $d = (int) Carbon::parse($rev)->diffInDays($hoy);
                $add('Baja', 'ficha-desactualizada', 'Ficha de empresa desactualizada', 'Última revisión el '.Carbon::parse($rev)->format('d/m/Y')." ($d días, límite ".self::DIAS_FICHA.')', $e, null,
                    'Actualizar la ficha: RUC, representantes y contratos.', 'Legal', 'No requiere');
            }
        }

        if (Permisos::puede($u, 'alertas', 'ver')) {
            $v = Alcance::aplicar(Alerta::query(), 'alertas', $u)->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))->where('estado', '!=', 'Cerrada')->whereDate('fecha_limite', '<', $hoy->toDateString());
            ($n = $v->count()) && $add('Media', 'planes-vencidos', 'Planes de acción vencidos', "$n actividades con fecha límite vencida y sin validar", null, null,
                'Reprogramar o cerrar cada actividad con su responsable.', 'Procesos y control', 'No requiere');
        }

        $orden = array_flip(self::PRIORIDADES);
        usort($h, fn ($a, $b) => $orden[$a['prioridad']] <=> $orden[$b['prioridad']] ?: ($b['impacto'] ?? 0) <=> ($a['impacto'] ?? 0));
        $claves = Alerta::where('tipo', 'INT')->where('estado', '!=', 'Cerrada')->pluck('clave')->all();
        foreach ($h as &$x) {
            $x['plan_creado'] = in_array($x['clave'], $claves, true);
        }
        unset($x);

        $resumen = ['por_prioridad' => array_map(fn ($p) => count(array_filter($h, fn ($x) => $x['prioridad'] === $p)), array_combine(self::PRIORIDADES, self::PRIORIDADES)),
            'impacto' => round(array_sum(array_column($h, 'impacto')), 2), 'total' => count($h)];

        return ['hallazgos' => $h, 'resumen' => $resumen];
    }

    /** @return array<string, array{ingresos: float, egresos: float, personal: float, gastos: array<string, float>}> por periodo */
    private function meses(User $u, Empresa $e): array
    {
        $m = [];
        foreach (Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)->where('empresa_id', $e->id)->where(fn ($q) => $q->whereNull('tipo_corte')->orWhere('tipo_corte', '!=', 'Proyección'))
            ->get(['periodo', 'clasificacion', 'cuenta_contable', 'concepto_contable', 'importe_sin_igv']) as $r) {
            $x = &$m[$r->periodo];
            $x ??= ['ingresos' => 0.0, 'egresos' => 0.0, 'personal' => 0.0, 'gastos' => []];
            $i = (float) $r->importe_sin_igv;
            if ($r->clasificacion === 'Ingreso') {
                $x['ingresos'] += $i;
            } elseif (in_array($r->clasificacion, ['Costo directo', 'Gasto operativo', 'Gasto financiero', 'Otros gastos'], true)) {
                $x['egresos'] += $i;
                str_starts_with((string) $r->cuenta_contable, '62') && $x['personal'] += $i;
                $r->clasificacion === 'Gasto operativo' && $x['gastos'][$r->concepto_contable] = ($x['gastos'][$r->concepto_contable] ?? 0) + $i;
            }
            unset($x);
        }
        ksort($m);

        return $m;
    }

    private function reglasResultados(User $u, Empresa $e, callable $add): void
    {
        $m = $this->meses($u, $e);
        if (count($m) < 2) {
            return;
        }
        $p = array_keys($m);
        [$p2, $p1] = array_slice($p, -2);
        foreach ($m[$p1]['gastos'] as $concepto => $v1) {
            $v2 = $m[$p2]['gastos'][$concepto] ?? 0.0;
            if ($v2 >= self::GASTO_MINIMO && $v1 / $v2 - 1 > self::ALZA_GASTO) {
                $add('Alta', 'alza-gasto:'.md5($concepto), "Incremento inusual de gasto: $concepto", "$p2 S/ ".number_format($v2, 2)." → $p1 S/ ".number_format($v1, 2).' (+'.round(($v1 / $v2 - 1) * 100).' %, límite '.(self::ALZA_GASTO * 100).' %)',
                    $e, $v1 - $v2, 'Revisar comprobantes y aprobaciones del gasto y confirmar si es recurrente.', 'Contabilidad', 'Contador principal');
            }
        }
        // Utilidad por mes; un mes con ingresos y sin personal está incompleto y no se usa (no se asume cero).
        $utilidad = [];
        foreach (array_slice($m, -6, null, true) as $per => $x) {
            if ($x['ingresos'] > 0 && $x['personal'] == 0.0) {
                continue;
            }
            $utilidad[$per] = ['u' => $x['ingresos'] - $x['egresos'], 'i' => $x['ingresos']];
        }
        $neg = array_filter($utilidad, fn ($x) => $x['u'] < 0);
        if (count($neg) >= self::MESES_PERDIDA) {
            $add('Crítica', 'perdidas-recurrentes', 'Pérdidas recurrentes', count($neg).' de los últimos '.count($utilidad).' meses con datos completos con utilidad negativa', $e, abs(array_sum(array_column($neg, 'u'))),
                'Evaluar precios de servicios internos, estructura de costos y continuidad. Es una decisión gerencial con evaluación profesional.', 'Gerencia', 'Contador principal y Gerencia');
        }
        $mg = array_values(array_map(fn ($x) => $x['i'] > 0 ? $x['u'] / $x['i'] : null, array_slice($utilidad, -3)));
        if (count($mg) === 3 && ! in_array(null, $mg, true) && $mg[0] > $mg[1] && $mg[1] > $mg[2] && $mg[0] - $mg[2] > 0.02) {
            $add('Media', 'margen-en-baja', 'Disminución sostenida de la rentabilidad', 'Margen neto: '.implode(' → ', array_map(fn ($x) => number_format($x * 100, 1).' %', $mg)), $e, null,
                'Analizar los costos directos y gastos variables de los últimos tres meses.', 'Contabilidad', 'Contador principal');
        }
    }

    private function reglaPresupuesto(User $u, Empresa $e, callable $add): void
    {
        $pr = Alcance::aplicar(Presupuesto::query(), 'presupuestos', $u)->where('empresa_id', $e->id)->whereNotNull('costos_presupuestados')->whereNotNull('gastos_presupuestados')->orderByDesc('periodo')->get();
        $m = $this->meses($u, $e);
        foreach ($pr as $p) {
            if (! isset($m[$p->periodo])) {
                continue;
            }
            $real = $m[$p->periodo]['egresos'];
            $ppto = (float) $p->costos_presupuestados + (float) $p->gastos_presupuestados;
            if ($ppto > 0 && $real / $ppto - 1 > self::DESVIACION_PRESUPUESTO) {
                $add('Media', 'desvio-presupuesto', 'Desviación presupuestaria', "{$p->periodo}: gasto real S/ ".number_format($real, 2).' frente a presupuesto S/ '.number_format($ppto, 2).' (+'.round(($real / $ppto - 1) * 100, 1).' %, límite '.(self::DESVIACION_PRESUPUESTO * 100).' %)',
                    $e, $real - $ppto, 'Solicitar el sustento de la desviación al responsable del centro de costos.', 'Presupuestos', 'No requiere');
            }

            return;     // solo el último mes que tiene presupuesto y resultados
        }
    }

    private function reglasTesoreria(User $u, ?int $empresaId, Carbon $hoy, callable $add): void
    {
        if (! Permisos::puede($u, 'bancos', 'ver') || ! Permisos::puede($u, 'cobros-pagos', 'ver') || ! Permisos::puede($u, 'deudas', 'ver') || ! Permisos::puede($u, 'rh-obligaciones', 'ver')) {
            return;
        }
        $r = $this->tesoreria->calcular($u, $empresaId, null, $hoy->toDateString());
        foreach ($r['proyeccion']['horizontes'] ?? [] as $dias => $hz) {
            if (($hz['saldo_minimo'] ?? 0) < 0) {
                $add('Crítica', 'deficit-caja', 'Déficit de caja proyectado', "En $dias días el saldo mínimo proyectado es S/ ".number_format($hz['saldo_minimo'], 2).' (salidas S/ '.number_format($hz['salidas'], 2).')',
                    $empresaId ? Empresa::find($empresaId) : null, abs($hz['saldo_minimo']), 'Reprogramar pagos, acelerar cobranzas o evaluar financiamiento. No ejecutar sin aprobación.', 'Tesorería', 'Contador principal');

                return;
            }
        }
    }
}

<?php

namespace App\Contabilidad;

use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\User;
use App\Registros\Alcance;
use Carbon\Carbon;

/**
 * Estado de resultados de un mes: una columna por empresa, las eliminaciones de operaciones entre vinculadas y el grupo (vista gerencial).
 * Sale del registro de resultados; no guarda nada. Cada columna indica qué tan firme es su información.
 */
final class EstadoResultados
{
    private const LINEAS_BASE = ['ingresos' => 'Ingreso', 'costos_directos' => 'Costo directo', 'gastos_operativos' => 'Gasto operativo', 'gastos_financieros' => 'Gasto financiero',
        'otros_ingresos' => 'Otros ingresos', 'otros_gastos' => 'Otros gastos', 'impuesto_renta' => 'Impuesto a la renta'];

    /**
     * @return array<string, mixed>
     */
    public function generar(User $u, string $periodo, ?int $empresa = null, ?string $corte = null): array
    {
        $empresas = Alcance::aplicar(Empresa::query(), 'empresas', $u)->when($empresa, fn ($q) => $q->where('id', $empresa))->orderBy('razon_social')->get(['id', 'razon_social', 'nombre_comercial']);
        $datos = $this->sumas($u, $periodo, $empresas->pluck('id')->all(), $corte);
        $previo = $this->sumas($u, Carbon::createFromFormat('Y-m-d', $periodo.'-01')->subMonth()->format('Y-m'), $empresas->pluck('id')->all(), $corte);

        $columnas = [];
        $total = $this->vacio();
        $elim = $this->vacio();
        $estados = [];
        foreach ($empresas as $e) {
            $d = $datos[$e->id] ?? null;
            $valores = $this->vacio();
            foreach ($d['lineas'] ?? [] as $clasif => $v) {
                $valores[$this->clave($clasif)] += $v['total'];
                $elim[$this->clave($clasif)] -= $v['vinculada'];
                $total[$this->clave($clasif)] += $v['total'];
            }
            $estado = $this->estado($d);
            $estados[] = $estado;
            $prevNeta = $this->subtotales($this->aValores($previo[$e->id] ?? null))['utilidad_neta'];
            $s = $this->subtotales($valores);
            $columnas[] = ['id' => $e->id, 'nombre' => $e->nombre_comercial ?: $e->razon_social, 'estado' => $estado, 'valores' => $this->redondear($valores + $s),
                'variacion' => $this->variacion($s['utilidad_neta'], $prevNeta)];
        }
        $respuesta = ['periodo' => $periodo, 'columnas' => $columnas, 'eliminaciones' => null, 'grupo' => null, 'avisos' => []];
        if ($empresa !== null) {
            return $respuesta;
        }
        $se = $this->subtotales($elim);
        $grupoValores = [];
        foreach (array_keys($this->vacio()) as $k) {
            $grupoValores[$k] = $total[$k] + $elim[$k];
        }
        $sg = $this->subtotales($grupoValores);
        $conDatos = array_values(array_filter($estados, fn ($x) => $x !== 'Sin datos'));
        $estadoGrupo = ! $conDatos ? 'Sin datos' : (in_array('Preliminar', $conDatos, true) ? 'Preliminar' : (count(array_unique($conDatos)) === 1 && $conDatos[0] === 'Cerrado' ? 'Cerrado' : 'Revisado'));
        $respuesta['eliminaciones'] = ['valores' => $this->redondear($elim + $se)];
        $respuesta['grupo'] = ['estado' => $estadoGrupo, 'valores' => $this->redondear($grupoValores + $sg), 'variacion' => $this->variacion($sg['utilidad_neta'], $this->netaGrupoPrevia($previo, $empresas->pluck('id')->all()))];
        $descuadre = round($se['utilidad_neta'], 2);
        if (abs($descuadre) > 0.5) {
            $respuesta['avisos'][] = 'Las operaciones entre vinculadas no cuadran: lo que se elimina como ingreso y lo que se elimina como costo o gasto difiere en S/ '.number_format(abs($descuadre), 2).'. Revise que ambas empresas hayan registrado la operación por el mismo importe.';
        }
        if (in_array('Preliminar', $estados, true)) {
            $respuesta['avisos'][] = 'Hay empresas con registros sin validar: las cifras del grupo son preliminares.';
        }

        return $respuesta;
    }

    /** @return array<int, array{lineas: array<string, array{total: float, vinculada: float}>, n: int, validados: int, cerrados: int}> */
    private function sumas(User $u, string $periodo, array $empresaIds, ?string $corte): array
    {
        $filas = Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)->where('periodo', $periodo)->whereIn('empresa_id', $empresaIds)->when($corte, fn ($q) => $q->where('tipo_corte', $corte))
            ->toBase()->selectRaw("empresa_id, clasificacion, vinculada, sum(importe_sin_igv) as total, count(*) as n, sum(case when estado in ('Validado','Cerrado') then 1 else 0 end) as validados, sum(case when estado = 'Cerrado' then 1 else 0 end) as cerrados")
            ->groupBy('empresa_id', 'clasificacion', 'vinculada')->get();
        $salida = [];
        foreach ($filas as $f) {
            $d = &$salida[$f->empresa_id];
            $d ??= ['lineas' => [], 'n' => 0, 'validados' => 0, 'cerrados' => 0];
            $d['lineas'][$f->clasificacion] ??= ['total' => 0.0, 'vinculada' => 0.0];
            $d['lineas'][$f->clasificacion]['total'] += (float) $f->total;
            $f->vinculada && $d['lineas'][$f->clasificacion]['vinculada'] += (float) $f->total;
            $d['n'] += (int) $f->n;
            $d['validados'] += (int) $f->validados;
            $d['cerrados'] += (int) $f->cerrados;
            unset($d);
        }

        return $salida;
    }

    private function estado(?array $d): string
    {
        return match (true) {
            ! $d || $d['n'] === 0 => 'Sin datos',
            $d['cerrados'] === $d['n'] => 'Cerrado',
            $d['validados'] === $d['n'] => 'Revisado',
            default => 'Preliminar',
        };
    }

    private function clave(string $clasificacion): string
    {
        return array_search($clasificacion, self::LINEAS_BASE, true) ?: 'ingresos';
    }

    /** @return array<string, float> */
    private function vacio(): array
    {
        return array_fill_keys(array_keys(self::LINEAS_BASE), 0.0);
    }

    /** @return array<string, float> */
    private function aValores(?array $d): array
    {
        $v = $this->vacio();
        foreach ($d['lineas'] ?? [] as $clasif => $x) {
            $v[$this->clave($clasif)] += $x['total'];
        }

        return $v;
    }

    /**
     * @param  array<string, float>  $v
     * @return array{utilidad_bruta: float, utilidad_operativa: float, utilidad_neta: float, margen_neto: float|null}
     */
    private function subtotales(array $v): array
    {
        $bruta = $v['ingresos'] - $v['costos_directos'];
        $operativa = $bruta - $v['gastos_operativos'];
        $neta = $operativa - $v['gastos_financieros'] + $v['otros_ingresos'] - $v['otros_gastos'] - $v['impuesto_renta'];

        return ['utilidad_bruta' => $bruta, 'utilidad_operativa' => $operativa, 'utilidad_neta' => $neta, 'margen_neto' => $v['ingresos'] > 0 ? $neta / $v['ingresos'] * 100 : null];
    }

    /** @param array<int, array<string, mixed>> $previo */
    private function netaGrupoPrevia(array $previo, array $ids): float
    {
        $v = $this->vacio();
        foreach ($ids as $id) {
            foreach ($previo[$id]['lineas'] ?? [] as $clasif => $x) {
                $v[$this->clave($clasif)] += $x['total'] - $x['vinculada'];
            }
        }

        return $this->subtotales($v)['utilidad_neta'];
    }

    private function variacion(float $actual, float $previa): ?float
    {
        return abs($previa) < 0.005 ? null : round(($actual - $previa) / abs($previa) * 100, 1);
    }

    /**
     * @param  array<string, float|null>  $v
     * @return array<string, float|null>
     */
    private function redondear(array $v): array
    {
        return array_map(fn ($x) => $x === null ? null : round($x, 2), $v);
    }
}

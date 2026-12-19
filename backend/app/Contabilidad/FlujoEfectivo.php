<?php

namespace App\Contabilidad;

use App\Models\Flujo;
use App\Models\User;
use App\Registros\Alcance;

/**
 * Flujo de efectivo de un año, mes a mes, armado con los registros de ingresos y egresos de Tesorería.
 * Operación = cobros y pagos del giro; Financiamiento = préstamos; Entre empresas del grupo = movimientos marcados como vinculados o transferencias internas.
 * No guarda nada: cada consulta recalcula desde el registro.
 */
final class FlujoEfectivo
{
    /** @return array<string, mixed> */
    public function generar(User $u, int $anio, ?int $empresa = null, ?string $corte = null): array
    {
        $filas = Alcance::aplicar(Flujo::query(), 'flujos', $u)->where('periodo', 'like', $anio.'-%')
            ->when($empresa, fn ($q) => $q->where('empresa_id', $empresa))->when($corte, fn ($q) => $q->where('tipo_corte', $corte))
            ->toBase()->selectRaw("periodo, entrada_salida, categoria, vinculada, sum(importe) as total, count(*) as n, sum(case when estado in ('Validado','Cerrado') then 1 else 0 end) as validados, sum(case when estado = 'Cerrado' then 1 else 0 end) as cerrados")
            ->groupBy('periodo', 'entrada_salida', 'categoria', 'vinculada')->get();

        $secciones = ['operacion' => [], 'financiamiento' => [], 'grupo' => []];
        $conteo = array_fill(1, 12, ['n' => 0, 'validados' => 0, 'cerrados' => 0]);
        foreach ($filas as $f) {
            $mes = (int) substr($f->periodo, 5, 2);
            $signo = $f->entrada_salida === 'Entrada' ? 1 : -1;
            if ($f->vinculada || $f->categoria === 'Transferencias internas') {
                $sec = 'grupo';
                $linea = $f->entrada_salida === 'Entrada' ? 'Recibido de empresas del grupo' : 'Entregado a empresas del grupo';
            } elseif ($f->categoria === 'Préstamos') {
                $sec = 'financiamiento';
                $linea = $f->entrada_salida === 'Entrada' ? 'Préstamos recibidos' : 'Pago de préstamos';
            } else {
                $sec = 'operacion';
                $linea = ($f->entrada_salida === 'Entrada' ? 'Cobros: ' : 'Pagos: ').$f->categoria;
            }
            $secciones[$sec][$linea] ??= array_fill(1, 12, 0.0);
            $secciones[$sec][$linea][$mes] += $signo * (float) $f->total;
            $conteo[$mes]['n'] += $f->n;
            $conteo[$mes]['validados'] += $f->validados;
            $conteo[$mes]['cerrados'] += $f->cerrados;
        }

        $neto = ['operacion' => array_fill(1, 12, 0.0), 'financiamiento' => array_fill(1, 12, 0.0), 'grupo' => array_fill(1, 12, 0.0)];
        $salida = [];
        foreach ($secciones as $clave => $lineas) {
            ksort($lineas);
            $lista = [];
            foreach ($lineas as $nombre => $v) {
                foreach ($v as $m => $x) {
                    $neto[$clave][$m] += $x;
                }
                $lista[] = ['nombre' => $nombre, 'valores' => $this->lista($v), 'total' => round(array_sum($v), 2)];
            }
            $salida[$clave] = ['lineas' => $lista, 'neto' => $this->lista($neto[$clave]), 'total' => round(array_sum($neto[$clave]), 2)];
        }
        $variacion = [];
        for ($m = 1; $m <= 12; $m++) {
            $variacion[] = round($neto['operacion'][$m] + $neto['financiamiento'][$m] + $neto['grupo'][$m], 2);
        }

        $estados = [];
        $avisos = [];
        for ($m = 1; $m <= 12; $m++) {
            $c = $conteo[$m];
            $estados[] = $c['n'] === 0 ? 'Sin datos' : ($c['validados'] < $c['n'] ? 'Preliminar' : ($c['cerrados'] === $c['n'] ? 'Cerrado' : 'Revisado'));
            if ($empresa === null && abs($neto['grupo'][$m]) > 0.5) {
                $avisos[] = sprintf('%s: lo entregado y lo recibido entre empresas del grupo difiere en S/ %s. Revise que ambas empresas registren la misma transferencia.', self::MESES[$m - 1], number_format(abs($neto['grupo'][$m]), 2));
            }
        }

        return ['anio' => $anio, 'meses' => self::MESES, 'estados' => $estados, 'operacion' => $salida['operacion'], 'financiamiento' => $salida['financiamiento'], 'grupo' => $salida['grupo'],
            'variacion' => $variacion, 'variacion_total' => round(array_sum($variacion), 2), 'avisos' => $avisos];
    }

    public const MESES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

    /** @param array<int, float> $v @return list<float> */
    private function lista(array $v): array
    {
        return array_map(fn ($x) => round($x, 2), array_values($v));
    }
}

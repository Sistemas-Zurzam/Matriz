<?php

namespace App\Importacion;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Lee el cronograma de pagos que entrega el banco (Excel o CSV). Busca la fila de títulos y reconoce las columnas por su nombre:
 * número, fecha de vencimiento, capital (o amortización), interés, seguros/comisiones y cuota total.
 */
final class LectorCronograma
{
    private const COLUMNAS = [
        'numero' => ['n', 'nro', 'no', 'numero', 'ncuota', 'nrocuota', 'cuota n', 'ndecuota', 'numerodecuota'],
        'fecha' => ['fecha', 'vencimiento', 'fechadevencimiento', 'fechadepago', 'fechavcto', 'fechavencimiento', 'fvencimiento'],
        'capital' => ['capital', 'amortizacion', 'amortizaciondecapital', 'principal', 'abonocapital'],
        'interes' => ['interes', 'intereses', 'interescompensatorio'],
        'otros' => ['otros', 'seguro', 'seguros', 'comision', 'comisiones', 'portes', 'gastos', 'segurodesgravamen', 'desgravamen', 'otroscargos'],
        'total' => ['cuota', 'total', 'importecuota', 'montocuota', 'totalcuota', 'cuotatotal', 'valorcuota'],
    ];

    /**
     * @return array{filas: list<array{numero: int, fecha_vencimiento: string, capital: float, interes: float, otros: float}>, errores: list<array{fila: int, mensaje: string}>, avisos: list<string>}
     */
    public function leer(string $ruta): array
    {
        $datos = $this->cargar($ruta)->getActiveSheet()->toArray(null, true, false, false);
        $res = ['filas' => [], 'errores' => [], 'avisos' => []];
        [$encab, $col] = $this->encabezado($datos);
        if ($encab === null) {
            $res['errores'][] = ['fila' => 1, 'mensaje' => 'No se encontró la fila de títulos. Debe tener al menos las columnas «Fecha» (de vencimiento) y «Capital» (o «Cuota» e «Interés»).'];

            return $res;
        }
        $previa = null;
        foreach (array_slice($datos, $encab + 1, null, true) as $i => $f) {
            $n = $i + 1;
            $v = fn (string $c) => isset($col[$c]) ? ($f[$col[$c]] ?? null) : null;
            if (collect($col)->every(fn ($k) => trim((string) ($f[$k] ?? '')) === '')) {
                continue;
            }
            $fecha = $this->fecha($v('fecha'));
            $capital = $this->monto($v('capital'));
            $interes = $this->monto($v('interes')) ?? 0.0;
            $otros = $this->monto($v('otros')) ?? 0.0;
            $total = $this->monto($v('total'));
            if ($capital === null && $total !== null) {
                $capital = round($total - $interes - $otros, 2);
            }
            if ($fecha === null && $capital === null && $total === null) {
                continue;                       // línea de totales o texto suelto
            }
            if ($fecha === null) {
                $res['errores'][] = ['fila' => $n, 'mensaje' => 'Fecha de vencimiento ausente o no reconocida (use dd/mm/aaaa).'];

                continue;
            }
            if ($capital === null || $capital < 0 || $interes < 0 || $otros < 0) {
                $res['errores'][] = ['fila' => $n, 'mensaje' => 'Capital, interés u otros ausentes o negativos.'];

                continue;
            }
            if ($previa && $fecha->lt($previa)) {
                $res['avisos'][] = "La fila $n tiene una fecha anterior a la de la fila previa.";
            }
            $previa = $fecha;
            $res['filas'][] = ['numero' => count($res['filas']) + 1, 'fecha_vencimiento' => $fecha->toDateString(), 'capital' => $capital, 'interes' => $interes, 'otros' => $otros];
        }
        if (! $res['filas'] && ! $res['errores']) {
            $res['errores'][] = ['fila' => $encab + 2, 'mensaje' => 'No hay cuotas debajo de los títulos.'];
        }
        if (count($res['filas']) > 360) {
            $res['errores'][] = ['fila' => 0, 'mensaje' => 'El cronograma tiene más de 360 cuotas.'];
        }

        return $res;
    }

    /** Excel tal cual; en CSV se detecta el separador (coma, punto y coma o tabulación) y la codificación, porque los bancos usan cualquiera. */
    private function cargar(string $ruta): Spreadsheet
    {
        $lector = IOFactory::createReaderForFile($ruta);
        if ($lector instanceof Csv) {
            $texto = (string) file_get_contents($ruta, false, null, 0, 20000);
            $lector->setInputEncoding(mb_check_encoding($texto, 'UTF-8') ? 'UTF-8' : 'Windows-1252');
            $mejor = ',';
            $max = 0;
            foreach ([',', ';', "\t"] as $sep) {
                $veces = substr_count(implode("\n", array_slice(explode("\n", $texto), 0, 25)), $sep);
                if ($veces > $max) {
                    [$mejor, $max] = [$sep, $veces];
                }
            }
            $lector->setDelimiter($mejor);
        }

        return $lector->load($ruta);
    }

    /** @return array{0: int|null, 1: array<string, int>} */
    private function encabezado(array $datos): array
    {
        foreach (array_slice($datos, 0, 25, true) as $i => $fila) {
            $col = [];
            foreach ($fila as $k => $texto) {
                $clave = $this->clave($texto);
                foreach (self::COLUMNAS as $campo => $alias) {
                    if (! isset($col[$campo]) && $clave !== '' && in_array($clave, $alias, true)) {
                        $col[$campo] = $k;
                    }
                }
            }
            if (isset($col['fecha']) && (isset($col['capital']) || (isset($col['total']) && isset($col['interes'])))) {
                return [$i, $col];
            }
        }

        return [null, []];
    }

    private function clave(mixed $t): string
    {
        $s = mb_strtolower(trim((string) $t));

        return preg_replace('/[^a-z0-9]/', '', strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']));
    }

    private function monto(mixed $v): ?float
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }
        if (is_numeric($v)) {
            return round((float) $v, 2);
        }
        $s = preg_replace('/(S\/\.?|\$|US|\s)/i', '', (string) $v);
        $s = match (true) {
            str_contains($s, ',') && str_contains($s, '.') => strrpos($s, ',') > strrpos($s, '.') ? str_replace(',', '.', str_replace('.', '', $s)) : str_replace(',', '', $s),
            str_contains($s, ',') => preg_match('/,\d{3}$/', $s) ? str_replace(',', '', $s) : str_replace(',', '.', $s),
            default => $s,
        };

        return is_numeric($s) ? round((float) $s, 2) : null;
    }

    private function fecha(mixed $v): ?Carbon
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }
        if (is_numeric($v)) {
            return $v > 20000 && $v < 80000 ? Carbon::instance(Date::excelToDateTimeObject((float) $v))->startOfDay() : null;
        }
        $s = trim((string) $v);
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'Y/m/d', 'd/m/y'] as $fmt) {
            try {
                $d = Carbon::createFromFormat('!'.$fmt, $s);
            } catch (\Throwable) {
                continue;
            }
            if ($d && $d->format($fmt) === $s) {
                return $d;
            }
        }

        return null;
    }
}

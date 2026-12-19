<?php

namespace App\Ntv;

use App\Models\Empresa;
use App\Models\NtvLinea;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Lee los reportes de origen de la conciliación de NTV (Excel o CSV) por el nombre de sus columnas, no por su posición.
 * Todo o nada: una fila con error cancela la carga. Una línea idéntica a otra ya cargada se omite y se informa.
 */
final class LectorNtv
{
    /** campo => alias (sin tildes, minúsculas). */
    private const ALIAS = [
        'ntv' => ['ntv', 'n ntv', 'nro ntv', 'numero ntv', 'nota de venta', 'nota venta', 'n nota de venta', 'nro nota de venta'],
        'empresa' => ['empresa', 'empresa vendedora', 'razon social', 'vendedora', 'ruc empresa', 'ruc'],
        'fecha' => ['fecha', 'fecha venta', 'fecha de venta', 'fecha entrega', 'fecha de entrega', 'fecha liquidacion', 'fecha de liquidacion', 'fecha emision', 'fecha de emision', 'fecha cobro'],
        'importe' => ['total', 'importe', 'monto', 'total venta', 'cobrado', 'monto cobrado', 'importe cobrado', 'bruto', 'monto bruto', 'total comprobante'],
        'costo' => ['costo productos', 'costo de productos', 'costo', 'devoluciones', 'devolucion', 'monto devuelto', 'neto', 'monto neto'],
        'sep' => ['separacion', 'monto separacion', 'importe separacion', 'costo distribucion', 'costo de distribucion', 'costo logistico', 'comision', 'comision pasarela'],
        'compensacion' => ['compensaciones', 'compensacion'],
        'estado' => ['estado', 'estado venta', 'estado logistico', 'estado de entrega', 'estado entrega'],
        'tipo' => ['tipo', 'tipo comprobante', 'tipo de comprobante', 'tipo doc', 'tipo de documento'],
        'medio' => ['medio', 'medio de pago', 'medio pago', 'forma de pago', 'medio separacion', 'medio de cobro'],
        'cuenta' => ['cuenta', 'cuenta receptora', 'cuenta destino', 'cuenta de abono', 'cuenta separacion', 'banco'],
        'operacion' => ['operacion', 'n operacion', 'nro operacion', 'numero de operacion', 'op', 'n op', 'nro op', 'operacion separacion', 'op separacion', 'n op separacion', 'n operacion separacion', 'codigo de operacion'],
        'documento' => ['documento', 'serie numero', 'serie y numero', 'serie-numero', 'comprobante', 'doc abono', 'documento abono', 'documento de abono', 'n comprobante'],
        'fecha_aux' => ['fecha separacion', 'fecha de separacion', 'fecha abono', 'fecha de abono'],
    ];

    /** Campos obligatorios de cada reporte (además de la NTV). */
    private const REQUERIDOS = ['ntv' => ['empresa', 'fecha', 'importe'], 'entregas' => [], 'pasarela' => ['importe'], 'comprob' => ['importe']];

    private function normal(mixed $v): string
    {
        $t = mb_strtolower(trim((string) $v));
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'º' => '', '°' => '', '.' => ' ', '/' => ' ', '_' => ' ']);

        return trim(preg_replace('/\s+/', ' ', $t));
    }

    /** @return array{ok: bool, simulacion: bool, fuente: string, leidas: int, creadas: int, duplicadas: int, errores: array, total_errores: int} */
    public function procesar(string $ruta, string $extension, string $fuente, User $u, bool $simular): array
    {
        $lector = IOFactory::createReader(match (strtolower($extension)) {
            'xlsx' => 'Xlsx', 'xls' => 'Xls', default => 'Csv',
        });
        if ($lector instanceof \PhpOffice\PhpSpreadsheet\Reader\Csv) {
            $lector->setDelimiter($this->delimitador($ruta));
        }
        $filas = $lector->load($ruta)->getActiveSheet()->toArray(null, false, false, false);
        [$cab, $mapa] = $this->encabezado($filas, $fuente);

        $empresas = [];
        foreach (Empresa::get(['id', 'ruc', 'razon_social', 'nombre_comercial']) as $e) {
            foreach ([$e->ruc, $e->razon_social, $e->nombre_comercial] as $n) {
                $n && $empresas[$this->normal($n)] = $e->id;
            }
        }
        $propios = ['ntv', 'empresa', 'fecha', 'importe', 'costo', 'sep', 'compensacion', 'estado', 'tipo', 'medio', 'cuenta', 'operacion', 'documento', 'fecha_aux'];
        $errores = [];
        $nuevas = [];
        $leidas = 0;
        foreach (array_slice($filas, $cab + 1, null, true) as $i => $f) {
            $get = fn (string $k) => isset($mapa[$k]) ? ($f[$mapa[$k]] ?? null) : null;
            $ntv = $this->texto($get('ntv'), 40);
            if ($ntv === null && trim(implode('', array_map('strval', $f))) === '') {
                continue;
            }
            $leidas++;
            $e = [];
            $ntv !== null ?: $e[] = 'Falta el n.º de NTV';
            $d = ['fuente' => $fuente, 'ntv' => $ntv, 'empresa_id' => null];
            foreach (self::REQUERIDOS[$fuente] as $campo) {
                trim((string) $get($campo)) !== '' ?: $e[] = "Falta {$campo}";
            }
            if ($fuente === 'ntv' && trim((string) $get('empresa')) !== '') {
                $d['empresa_id'] = $empresas[$this->normal($get('empresa'))] ?? null;
                $d['empresa_id'] ?: $e[] = 'La empresa «'.trim((string) $get('empresa')).'» no está registrada (use la razón social o el RUC)';
            }
            foreach (['importe' => 'importe', 'costo' => 'importe_aux', 'sep' => 'importe_sep', 'compensacion' => 'compensacion'] as $k => $col) {
                $v = $this->numero($get($k));
                if (trim((string) $get($k)) !== '' && $v === null) {
                    $e[] = "El valor de {$k} no es un número";
                }
                $d[$col] = $v === null ? null : round($v, 2);
            }
            foreach (['fecha' => 'fecha', 'fecha_aux' => 'fecha_aux'] as $k => $col) {
                $d[$col] = $this->fecha($get($k));
                if (trim((string) $get($k)) !== '' && $d[$col] === null) {
                    $e[] = "La fecha de {$k} no es válida";
                }
            }
            $d['estado_fuente'] = $this->texto($get('estado'), 30) ?? ($fuente === 'ntv' ? 'Vigente' : null);
            $d['tipo'] = $this->texto($get('tipo'), 30);
            $d['medio'] = $this->texto($get('medio'), 40);
            $d['cuenta'] = $this->texto($get('cuenta'), 100);
            $d['operacion'] = $this->texto($get('operacion'), 60);
            $d['documento'] = $this->texto($get('documento'), 60);
            $extra = [];
            foreach ($mapa as $campo => $col) {
                if (! in_array($campo, $propios, true)) {
                    $extra[$campo] = $this->texto($f[$col] ?? null, 255);
                }
            }
            $d['datos'] = array_filter($extra, fn ($x) => $x !== null) ?: null;
            if ($e) {
                $errores[] = ['fila' => $i + 1, 'errores' => $e];

                continue;
            }
            $nuevas[] = $d;
        }
        if ($leidas === 0 && ! $errores) {
            $errores[] = ['fila' => $cab + 1, 'errores' => ['El archivo no tiene filas debajo de los encabezados']];
        }

        $creadas = 0;
        $duplicadas = 0;
        if (! $errores) {
            DB::beginTransaction();
            try {
                foreach ($nuevas as $d) {
                    $huella = NtvLinea::huella($d);
                    if (NtvLinea::where('huella', $huella)->exists()) {
                        $duplicadas++;

                        continue;
                    }
                    $l = new NtvLinea($d);
                    $l->forceFill(['huella' => $huella, 'creado_por' => $u->id])->save();
                    $creadas++;
                }
                $simular || ! $creadas ? DB::rollBack() : DB::commit();
            } catch (\Throwable $ex) {
                DB::rollBack();
                throw $ex;
            }
        }

        return ['ok' => ! $errores, 'simulacion' => $simular, 'fuente' => $fuente, 'leidas' => $leidas, 'creadas' => $creadas, 'duplicadas' => $duplicadas,
            'errores' => array_slice($errores, 0, 50), 'total_errores' => count($errores)];
    }

    private function delimitador(string $ruta): string
    {
        $c = [',' => 0, ';' => 0, "\t" => 0, '|' => 0];
        $h = fopen($ruta, 'r');
        for ($i = 0; $i < 30 && ($l = fgets($h)) !== false; $i++) {
            foreach ($c as $d => $_) {
                $c[$d] += substr_count($l, $d);
            }
        }
        fclose($h);
        arsort($c);

        return array_key_first($c);
    }

    private function encabezado(array $filas, string $fuente): array
    {
        foreach (array_slice($filas, 0, 20, true) as $i => $f) {
            $mapa = [];
            foreach ($f as $col => $valor) {
                $n = $this->normal($valor);
                foreach (self::ALIAS as $campo => $alias) {
                    if (! isset($mapa[$campo]) && in_array($n, $alias, true)) {
                        $mapa[$campo] = $col;
                    }
                }
                // columnas sin alias conocido se guardan como datos adicionales con su propio nombre
                if ($n !== '' && ! in_array($n, array_merge(...array_values(self::ALIAS)), true)) {
                    $mapa[str_replace(' ', '_', $n)] = $col;
                }
            }
            if (isset($mapa['ntv']) && count($mapa) >= 2) {
                $faltan = array_filter(self::REQUERIDOS[$fuente], fn ($c) => ! isset($mapa[$c]));
                abort_if($faltan, 422, 'Al reporte le faltan columnas: '.implode(', ', $faltan).'.');

                return [$i, $mapa];
            }
        }
        abort(422, 'No se encontraron los encabezados. Debe haber una columna con el n.º de NTV (nota de venta).');
    }

    private function texto(mixed $v, int $max): ?string
    {
        $t = trim((string) $v);

        return $t === '' ? null : mb_substr($t, 0, $max);
    }

    private function fecha(mixed $v): ?string
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }
        try {
            if (is_numeric($v) && (float) $v > 20000) {
                return Date::excelToDateTimeObject((float) $v)->format('Y-m-d');
            }
            $t = trim((string) $v);
            if (preg_match('#^(\d{1,2})[/-](\d{1,2})[/-](\d{4})#', $t, $m)) {
                return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : null;
            }
            if (preg_match('#^\d{4}-\d{2}-\d{2}#', $t)) {
                return Carbon::parse(substr($t, 0, 10))->toDateString();
            }
        } catch (\Throwable) {
        }

        return null;
    }

    private function numero(mixed $v): ?float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $t = trim((string) $v);
        if ($t === '') {
            return null;
        }
        $neg = str_starts_with($t, '(') && str_ends_with($t, ')');
        $t = preg_replace('/[^\d.\-]/', '', str_replace(',', '', $t));
        if ($t === '' || ! is_numeric($t)) {
            return null;
        }

        return $neg ? -abs((float) $t) : (float) $t;
    }
}

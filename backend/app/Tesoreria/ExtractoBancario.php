<?php

namespace App\Tesoreria;

use App\Models\Cuenta;
use App\Models\MovimientoBancario;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Lee el extracto de un banco (Excel o CSV) y lo guarda como movimientos de una cuenta.
 * Reconoce las columnas por su nombre (no por su posición): fecha, n.º de documento u operación, código, concepto,
 * y el importe en una columna (con signo) o en dos (cargo/abono). Todo o nada: una fila con error cancela la carga.
 * Una línea que ya está cargada (misma cuenta, documento, fecha e importe) se omite y se informa.
 */
final class ExtractoBancario
{
    private const ALIAS = [
        'fecha' => ['fecha', 'fecha operacion', 'fecha de operacion', 'fecha valuta', 'fecha movimiento'],
        'nro_documento' => ['n documento', 'no documento', 'nro documento', 'numero documento', 'n de documento', 'nro operacion', 'n operacion', 'numero de operacion', 'operacion', 'documento', 'referencia', 'nro de operacion'],
        'codigo' => ['codigo', 'cod', 'cod operacion'],
        'concepto' => ['concepto', 'descripcion', 'detalle', 'glosa', 'descripcion operacion'],
        'importe' => ['importe', 'monto'],
        'cargo' => ['cargo', 'cargos', 'retiro', 'retiros', 'debe', 'egreso', 'egresos'],
        'abono' => ['abono', 'abonos', 'deposito', 'depositos', 'haber', 'ingreso', 'ingresos'],
    ];

    private function normal(mixed $v): string
    {
        $t = mb_strtolower(trim((string) $v));
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'º' => '', '°' => '', '.' => ' ', '/' => ' ']);

        return trim(preg_replace('/\s+/', ' ', $t));
    }

    /** @return array{ok: bool, simulacion: bool, leidas: int, creadas: int, duplicadas: int, sin_categoria: int, errores: array, total_errores: int, ids: int[]} */
    public function procesar(string $ruta, string $extension, Cuenta $cuenta, User $u, bool $simular): array
    {
        $lector = IOFactory::createReader(match (strtolower($extension)) {
            'xlsx' => 'Xlsx', 'xls' => 'Xls', default => 'Csv',
        });
        if ($lector instanceof \PhpOffice\PhpSpreadsheet\Reader\Csv) {
            $lector->setDelimiter($this->delimitador($ruta));
        }
        $filas = $lector->load($ruta)->getActiveSheet()->toArray(null, false, false, false);
        [$fila, $mapa] = $this->encabezado($filas);
        $errores = [];
        $nuevos = [];
        $leidas = 0;
        $cat = new Categorizador();
        foreach (array_slice($filas, $fila + 1, null, true) as $i => $f) {
            $n = $i + 1;
            $get = fn (string $k) => isset($mapa[$k]) ? ($f[$mapa[$k]] ?? null) : null;
            if (trim((string) $get('fecha').(string) $get('concepto')) === '') {
                continue;
            }
            $leidas++;
            $fecha = $this->fecha($get('fecha'));
            $importe = isset($mapa['importe']) ? $this->numero($get('importe')) : ($this->numero($get('abono')) ?? 0.0) - ($this->numero($get('cargo')) ?? 0.0);
            $concepto = trim((string) $get('concepto'));
            $e = [];
            $fecha ?: $e[] = 'La fecha no es válida';
            $concepto !== '' ?: $e[] = 'Falta el concepto';
            if ($importe === null) {
                $e[] = 'El importe no es un número';
            } elseif ($importe == 0.0) {
                $e[] = 'El importe es cero';
            }
            if ($e) {
                $errores[] = ['fila' => $n, 'errores' => $e];

                continue;
            }
            $nuevos[] = ['fecha' => $fecha, 'nro_documento' => $this->texto($get('nro_documento'), 60), 'codigo' => $this->texto($get('codigo'), 30),
                'concepto' => mb_substr($concepto, 0, 255), 'importe' => round($importe, 2), 'categoria' => $cat->para($concepto)];
        }
        if ($leidas === 0 && ! $errores) {
            $errores[] = ['fila' => $fila + 1, 'errores' => ['El archivo no tiene movimientos debajo de los encabezados']];
        }

        $duplicadas = 0;
        $ids = [];
        if (! $errores) {
            DB::beginTransaction();
            try {
                foreach ($nuevos as $m) {
                    if ($m['nro_documento'] !== null && MovimientoBancario::where('cuenta_id', $cuenta->id)->where('nro_documento', $m['nro_documento'])->whereDate('fecha', $m['fecha'])->where('importe', $m['importe'])->exists()) {
                        $duplicadas++;

                        continue;
                    }
                    $reg = new MovimientoBancario($m + ['empresa_id' => $cuenta->empresa_id, 'cuenta_id' => $cuenta->id]);
                    $reg->creado_por = $u->id;
                    $reg->save();
                    $ids[] = $reg->id;
                }
                $simular || ! $ids ? DB::rollBack() : DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                throw $e;
            }
        }

        return ['ok' => ! $errores, 'simulacion' => $simular, 'leidas' => $leidas, 'creadas' => count($ids), 'duplicadas' => $duplicadas,
            'sin_categoria' => count(array_filter($nuevos, fn ($m) => $m['categoria'] === null)), 'errores' => array_slice($errores, 0, 50), 'total_errores' => count($errores), 'ids' => $ids];
    }

    /** El separador más frecuente en las primeras líneas (los bancos usan coma, punto y coma o tabulación). */
    private function delimitador(string $ruta): string
    {
        $cuenta = [',' => 0, ';' => 0, "\t" => 0, '|' => 0];
        $h = fopen($ruta, 'r');
        for ($i = 0; $i < 30 && ($l = fgets($h)) !== false; $i++) {
            foreach ($cuenta as $d => $_) {
                $cuenta[$d] += substr_count($l, $d);
            }
        }
        fclose($h);
        arsort($cuenta);

        return array_key_first($cuenta);
    }

    /** Busca la fila de encabezados (de las primeras 20) y asigna cada campo a su columna. */
    private function encabezado(array $filas): array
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
            }
            if (isset($mapa['fecha'], $mapa['concepto']) && (isset($mapa['importe']) || isset($mapa['cargo']) || isset($mapa['abono']))) {
                return [$i, $mapa];
            }
        }
        abort(422, 'No se encontraron los encabezados del extracto. Debe haber columnas de fecha, concepto e importe (o cargo y abono).');
    }

    private function texto(mixed $v, int $max): ?string
    {
        $t = trim((string) $v);

        return $t === '' ? null : mb_substr($t, 0, $max);
    }

    private function fecha(mixed $v): ?string
    {
        if ($v === null || $v === '') {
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

    /** Admite «1,234.56», «-1234.5», «(100.00)» y «S/ 1 234.56». Vacío = null. */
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

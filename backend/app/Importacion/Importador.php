<?php

namespace App\Importacion;

use App\Contabilidad\CierreMensual;
use App\Models\Empresa;
use App\Models\ItemCatalogo;
use App\Models\Marca;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\EsquemaFormulario;
use App\Registros\Permisos;
use App\Registros\Recursos;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Carga la plantilla «Zurzam Matriz Maestra 2027» (encabezados en la fila 7, datos desde la 8).
 * Todo o nada: si una sola fila tiene error no se guarda nada y se informa fila por fila.
 * Las columnas con fórmula (Disponible, Costo total…) se ignoran: las calcula el sistema.
 */
final class Importador
{
    public const FILA_ENCABEZADO = 7;

    public const MAX_FILAS = 5000;

    /** hoja => [recurso, texto con el que debe empezar el encabezado de la columna B, columna => campo] */
    public const HOJAS = [
        'Empresas' => ['empresas', 'RUC', ['B' => 'ruc', 'C' => 'razon_social', 'D' => 'nombre_comercial', 'E' => 'actividad', 'F' => 'estado_ruc', 'G' => 'fecha_constitucion', 'H' => 'capital_social', 'I' => 'regimen_tributario', 'J' => 'regimen_laboral', 'K' => 'representante_legal', 'L' => 'domicilio_fiscal', 'M' => 'clientes', 'N' => 'costo_adm_mensual', 'O' => 'sustento', 'P' => 'observaciones',
            // Columnas agregadas a la plantilla para la ficha completa (ver php artisan plantilla:matriz).
            'Q' => 'condicion_tributaria', 'R' => 'gerente', 'S' => 'sedes', 'T' => 'servicios_presta', 'U' => 'servicios_recibe', 'V' => 'costo_tributario_mensual', 'W' => 'costo_laboral_mensual', 'X' => 'licencias_permisos', 'Y' => 'contratos_empresariales', 'Z' => 'estado_operativo', 'AA' => 'fecha_ultima_revision', 'AB' => 'licencias_vence']],
        'Socios' => ['socios', 'RUC', ['B' => '@ruc', 'D' => 'socio', 'E' => 'tipo_persona', 'F' => 'participacion_directa', 'G' => 'participacion_indirecta', 'H' => 'grupo', 'I' => 'cargo', 'J' => 'fecha_vigencia', 'K' => 'aportes', 'L' => 'sustento', 'M' => 'observaciones']],
        'T_Bancos' => ['bancos', 'RUC', ['B' => '@ruc', 'D' => 'fecha_corte', 'E' => 'banco', 'F' => 'ultimos4', 'G' => 'moneda', 'H' => 'tipo_cambio', 'I' => 'saldo_extracto', 'J' => 'saldo_libros', 'K' => 'fondos_restringidos', 'N' => 'sustento', 'O' => 'observaciones']],
        'T_Deudas' => ['deudas', 'RUC', ['B' => '@ruc', 'D' => 'acreedor', 'E' => 'tipo', 'F' => 'moneda', 'G' => 'fecha_corte', 'H' => 'monto_original', 'I' => 'capital_pendiente', 'J' => 'cuota', 'K' => 'tasa', 'L' => 'proximo_vencimiento', 'M' => 'cuotas_pendientes', 'N' => 'garantia', 'O' => 'estado_deuda', 'P' => 'sustento', 'Q' => 'observaciones']],
        'T_Cobros_Pagos' => ['cobros-pagos', 'RUC', ['B' => '@ruc', 'D' => 'tipo', 'E' => 'contraparte', 'F' => 'ruc_contraparte', 'G' => 'vinculada', 'H' => 'documento', 'I' => 'fecha_emision', 'J' => 'fecha_vencimiento', 'K' => 'fecha_corte', 'L' => 'saldo', 'M' => 'estado_pago', 'O' => 'sustento', 'P' => 'observaciones']],
        'T_Flujo' => ['flujos', 'RUC', ['B' => '@ruc', 'D' => 'periodo', 'E' => 'tipo_corte', 'F' => '@marca_o_centro', 'G' => 'entrada_salida', 'H' => 'categoria', 'I' => 'detalle', 'J' => 'vinculada', 'K' => 'importe', 'L' => 'fecha_corte', 'M' => 'sustento', 'N' => 'observaciones']],
        'T_Intergrupo' => ['transferencias-internas', 'ID', ['B' => 'referencia', 'C' => 'fecha', 'D' => '@ruc_origen', 'E' => 'origen', 'F' => '@ruc_destino', 'G' => 'destino', 'H' => 'tipo', 'I' => 'concepto', 'J' => 'importe', 'K' => 'documento', 'L' => 'saldo_pendiente', 'M' => 'sustento', 'N' => 'observaciones']],
        'C_Resultados' => ['contab-resultados', 'RUC', ['B' => '@ruc', 'D' => 'periodo', 'E' => 'tipo_corte', 'F' => '@marca_o_centro', 'G' => 'cuenta_contable', 'H' => 'concepto_contable', 'I' => 'clasificacion', 'J' => 'fijo_variable', 'K' => 'vinculada', 'L' => 'importe_sin_igv', 'M' => 'sustento', 'N' => 'observaciones']],
        'C_Balance' => ['contab-balances', 'RUC', ['B' => '@ruc', 'D' => 'fecha_corte', 'E' => 'cuenta_contable', 'F' => 'concepto_contable', 'G' => 'grupo_contable', 'H' => 'importe_saldo', 'I' => 'naturaleza', 'J' => 'vinculada', 'K' => 'contraparte', 'L' => 'sustento', 'M' => 'observaciones']],
        'RH_Dotacion' => ['dotacion', 'RUC', ['B' => '@ruc', 'D' => 'periodo', 'E' => 'tipo_corte', 'F' => '@area', 'G' => '@marca', 'H' => 'modalidad', 'I' => 'personas', 'J' => 'remuneracion', 'K' => 'aportes', 'L' => 'provision', 'M' => 'otros', 'O' => 'jornada', 'P' => 'sustento', 'Q' => 'observaciones']],
        'RH_Obligaciones' => ['rh-obligaciones', 'RUC', ['B' => '@ruc', 'D' => 'fecha_corte', 'E' => 'categoria', 'F' => 'caso', 'G' => 'descripcion', 'H' => 'personas', 'I' => 'monto', 'J' => 'base_importe', 'K' => 'vencimiento', 'L' => 'prioridad', 'M' => 'estado_caso', 'N' => 'accion', 'O' => 'sustento', 'P' => 'observaciones']],
    ];

    /** Campos que identifican un registro; si ya existe uno igual la fila se rechaza como duplicada. */
    private const CLAVES = [
        'empresas' => ['ruc'],
        'socios' => ['empresa_id', 'socio', 'fecha_vigencia'],
        'bancos' => ['empresa_id', 'fecha_corte', 'banco', 'ultimos4'],
        'deudas' => ['empresa_id', 'acreedor', 'tipo', 'fecha_corte'],
        'cobros-pagos' => ['empresa_id', 'tipo', 'documento'],
        'flujos' => ['empresa_id', 'periodo', 'tipo_corte', 'marca_id', 'centro_costo_id', 'entrada_salida', 'categoria', 'detalle'],
        'transferencias-internas' => ['referencia'],
        'dotacion' => ['empresa_id', 'periodo', 'tipo_corte', 'area_id', 'marca_id', 'modalidad'],
        'rh-obligaciones' => ['empresa_id', 'categoria', 'caso', 'fecha_corte'],
        'contab-resultados' => ['empresa_id', 'periodo', 'tipo_corte', 'marca_id', 'centro_costo_id', 'cuenta_contable', 'clasificacion', 'vinculada'],
        'contab-balances' => ['empresa_id', 'fecha_corte', 'cuenta_contable', 'vinculada', 'contraparte'],
    ];

    /** Hojas de la plantilla que esta versión no carga (se avisa, no se ignoran en silencio). */
    private const DIFERIDAS = ['Control', 'C_Tributos', 'C_Intergrupo'];

    /** @return array{ok: bool, simulacion: bool, hojas: array, total_creadas: int, total_errores: int, ids: array} */
    public function procesar(string $ruta, User $usuario, bool $simular): array
    {
        $libro = IOFactory::load($ruta);
        $hojas = [];
        $ids = [];
        $errores = 0;
        $creadas = 0;

        DB::beginTransaction();
        try {
            foreach (self::HOJAS as $nombre => [$recurso, $encab, $cols]) {
                $hoja = $libro->getSheetByName($nombre);
                if (! $hoja) {
                    continue;
                }
                $def = Recursos::get($recurso);
                if (! Permisos::puede($usuario, $recurso, 'crear')) {
                    if ($this->tieneDatos($hoja, $cols)) {
                        $hojas[] = ['hoja' => $nombre, 'recurso' => $recurso, 'omitida' => 'Su perfil no puede cargar esta hoja', 'creadas' => 0, 'errores' => [], 'total_errores' => 0];
                    }

                    continue;
                }
                $r = $this->hoja($hoja, $nombre, $recurso, $encab, $cols, $def, $usuario);
                $hojas[] = $r['resumen'];
                $ids[$recurso] = array_merge($ids[$recurso] ?? [], $r['ids']);
                // Lo que la carga creó por su cuenta (catálogos, personas) también se anota para poder revertir el lote.
                foreach (['catalogos', 'personas'] as $aux) {
                    if (! empty($r[$aux])) {
                        $ids[$aux] = array_merge($ids[$aux] ?? [], $r[$aux]);
                    }
                }
                $errores += $r['resumen']['total_errores'];
                $creadas += $r['resumen']['creadas'];
            }
            foreach (self::DIFERIDAS as $nombre) {
                if (($h = $libro->getSheetByName($nombre)) && $nombre !== 'Control' && $this->tieneDatos($h, array_fill_keys(range('B', 'R'), true))) {
                    $hojas[] = ['hoja' => $nombre, 'recurso' => null, 'omitida' => 'No se carga en esta versión (queda para una etapa posterior)', 'creadas' => 0, 'errores' => [], 'total_errores' => 0];
                }
            }
            $ok = $errores === 0;
            ($ok && ! $simular) ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return ['ok' => $ok, 'simulacion' => $simular, 'hojas' => $hojas, 'total_creadas' => $creadas, 'total_errores' => $errores, 'ids' => $ok && ! $simular ? $ids : []];
    }

    private function tieneDatos(Worksheet $hoja, array $cols): bool
    {
        for ($f = self::FILA_ENCABEZADO + 1; $f <= min($hoja->getHighestDataRow(), self::MAX_FILAS); $f++) {
            foreach (array_keys($cols) as $c) {
                if (trim((string) $hoja->getCell($c.$f)->getValue()) !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    private function hoja(Worksheet $hoja, string $nombre, string $recurso, string $encab, array $cols, array $def, User $usuario): array
    {
        $res = ['hoja' => $nombre, 'recurso' => $recurso, 'creadas' => 0, 'errores' => [], 'total_errores' => 0];
        $error = function (int $fila, array $mensajes) use (&$res) {
            $res['total_errores']++;
            if (count($res['errores']) < 200) {
                $res['errores'][] = ['fila' => $fila, 'mensajes' => $mensajes];
            }
        };

        if (! str_starts_with(mb_strtoupper(trim((string) $hoja->getCell('B'.self::FILA_ENCABEZADO)->getValue())), $encab)) {
            $error(self::FILA_ENCABEZADO, ['La hoja no tiene el formato de la plantilla (encabezados en la fila 7).']);

            return ['resumen' => $res, 'ids' => []];
        }
        $ultima = $hoja->getHighestDataRow();
        if ($ultima > self::MAX_FILAS) {
            $error($ultima, ['La hoja supera el máximo de '.self::MAX_FILAS.' filas.']);

            return ['resumen' => $res, 'ids' => []];
        }

        $tipos = [];
        foreach ($def['reglas'] as $clave => $reglas) {
            $tipos[$clave] = EsquemaFormulario::campo($clave, $reglas);
        }
        $modelo = $def['modelo'];
        $ids = [];
        $catalogosNuevos = [];
        $personasNuevas = [];

        for ($f = self::FILA_ENCABEZADO + 1; $f <= $ultima; $f++) {
            $datos = [];
            $problemas = [];
            $sinRuc = [];
            $nombres = [];
            $vacia = true;
            foreach ($cols as $col => $campo) {
                $celda = $hoja->getCell($col.$f);
                $v = $celda->getValue();
                if ($v === null || (is_string($v) && trim($v) === '')) {
                    continue;
                }
                $vacia = false;
                if (is_string($v) && str_starts_with(trim($v), '=')) {
                    $problemas[] = "Columna $col: no se admiten fórmulas, escriba el valor.";

                    continue;
                }
                if (in_array($campo, ['@area', '@marca', '@marca_o_centro'], true)) {
                    $nombres[$campo] = trim((string) $v);

                    continue;
                }
                if (str_starts_with($campo, '@')) {
                    $destino = ['@ruc' => 'empresa_id', '@ruc_origen' => 'empresa_origen_id', '@ruc_destino' => 'empresa_destino_id'][$campo];
                    $ruc = $this->ruc($v);
                    $id = Empresa::where('ruc', $ruc)->value('id');
                    if ($id === null) {
                        $problemas[] = "Columna $col: el RUC $ruc no está registrado en Empresas.";
                        $sinRuc[] = $destino;
                    } else {
                        $datos[$destino] = $id;
                    }

                    continue;
                }
                $datos[$campo] = $this->normalizar($v, $celda, $tipos[$campo] ?? ['tipo' => 'texto', 'opciones' => null], $campo);
            }
            if ($vacia) {
                continue;
            }
            foreach ($nombres as $campo => $texto) {
                $problemas = array_merge($problemas, $this->resolverNombre($campo, $texto, $datos, $catalogosNuevos));
            }
            if (! Alcance::permiteEmpresas($usuario, [$datos['empresa_id'] ?? null, $datos['empresa_origen_id'] ?? null, $datos['empresa_destino_id'] ?? null])) {
                $problemas[] = 'La fila corresponde a una empresa que usted no tiene asignada.';
            }

            $periodoCierre = CierreMensual::periodoDe($recurso, $datos);
            if ($periodoCierre && isset($datos['empresa_id']) && CierreMensual::estaCerrado((int) $datos['empresa_id'], $periodoCierre)) {
                $problemas[] = 'El mes '.$periodoCierre.' está cerrado contablemente para esa empresa.';
            }

            $reglas = $def['reglas'];
            foreach (['empresas' => 'ruc', 'transferencias-internas' => 'referencia'] as $r => $u) {
                if ($r === $recurso) {
                    $reglas[$u][] = Rule::unique((new $modelo)->getTable(), $u);
                }
            }
            $v = Validator::make($datos, $reglas);
            if ($v->fails()) {
                // Si el RUC ya se reportó como no registrado, no se repite como «campo obligatorio».
                $problemas = array_merge($problemas, collect($v->errors()->messages())->except($sinRuc)->flatten()->all());
            }
            if (! $problemas && $this->duplicada($modelo, $recurso, $datos)) {
                $problemas[] = 'Registro duplicado: ya existe en el sistema o está repetido en el archivo.';
            }
            if ($problemas) {
                $error($f, $problemas);

                continue;
            }

            $reg = new $modelo($datos);
            $reg->creado_por = $usuario->id;
            $reg->save();
            if ($recurso === 'socios' && $reg->personaNueva) {
                $personasNuevas[] = $reg->persona_id;
            }
            $ids[] = $reg->id;
            $res['creadas']++;
        }

        return ['resumen' => $res, 'ids' => $ids, 'catalogos' => $catalogosNuevos, 'personas' => $personasNuevas];
    }

    /**
     * Área, marca y centro de costo se escriben por nombre en la plantilla y se guardan como clave.
     * Las marcas deben existir ya en la ficha de la empresa; las áreas y centros de costo nuevos se crean en el catálogo.
     *
     * @return string[] problemas encontrados
     */
    private function resolverNombre(string $campo, string $texto, array &$datos, array &$catalogosNuevos): array
    {
        $empresa = $datos['empresa_id'] ?? null;
        $marca = $empresa ? Marca::where('empresa_id', $empresa)->whereRaw('LOWER(nombre) = ?', [mb_strtolower($texto)])->value('id') : null;
        if ($campo === '@marca') {
            if ($marca === null) {
                return $empresa ? ["La marca «{$texto}» no está registrada en la ficha de esa empresa (agréguela en Empresas → Marcas)."] : [];
            }
            $datos['marca_id'] = $marca;

            return [];
        }
        if ($campo === '@marca_o_centro' && $marca !== null) {
            $datos['marca_id'] = $marca;

            return [];
        }
        [$tipo, $destino] = $campo === '@area' ? ['departamento', 'area_id'] : ['centro_costo', 'centro_costo_id'];
        $item = ItemCatalogo::where('tipo', $tipo)->whereRaw('LOWER(nombre) = ?', [mb_strtolower($texto)])->first();
        if (! $item) {
            if (mb_strlen($texto) > 255) {
                return ['El nombre es demasiado largo.'];
            }
            $item = new ItemCatalogo(['tipo' => $tipo, 'nombre' => $texto]);
            $item->save();
            $catalogosNuevos[] = $item->id;
        }
        $datos[$destino] = $item->id;

        return [];
    }

    private function duplicada(string $modelo, string $recurso, array $datos): bool
    {
        $q = $modelo::query();
        foreach (self::CLAVES[$recurso] as $k) {
            if ($k === 'socio') {                      // el socio se identifica por su nombre (persona o empresa del grupo)
                $q->llamado((string) ($datos['socio'] ?? ''));

                continue;
            }
            $x = $datos[$k] ?? null;
            $x === null ? $q->whereNull($k) : $q->where($k, $x);
        }

        return $q->exists();
    }

    private function ruc(mixed $v): string
    {
        $s = is_float($v) || is_int($v) ? sprintf('%.0f', $v) : preg_replace('/\s+/', '', (string) $v);

        return ctype_digit($s) && strlen($s) < 11 ? str_pad($s, 11, '0', STR_PAD_LEFT) : $s;
    }

    private function normalizar(mixed $v, Cell $celda, array $campo, string $clave): mixed
    {
        switch ($campo['tipo']) {
            case 'numero':
            case 'entero':
                if (is_numeric($v)) {
                    return round((float) $v, 4);
                }
                $s = preg_replace('/(S\/\.?|\$|\s)/i', '', (string) $v);
                $s = match (true) {
                    str_contains($s, ',') && str_contains($s, '.') => str_replace(',', '', $s),
                    (bool) preg_match('/^-?\d+,\d{1,2}$/', $s) => str_replace(',', '.', $s),
                    default => str_replace(',', '', $s),
                };

                return is_numeric($s) ? round((float) $s, 4) : (string) $v;
            case 'fecha':
                return $this->fecha($v, $celda)?->format('Y-m-d') ?? (string) $v;
            case 'periodo':
                if (is_numeric($v)) {
                    return $this->fecha($v, $celda)?->format('Y-m') ?? (string) $v;
                }
                $s = trim((string) $v);
                if (preg_match('/^(\d{4})[-\/](\d{1,2})$/', $s, $m)) {
                    return sprintf('%04d-%02d', $m[1], $m[2]);
                }
                if (preg_match('/^(\d{1,2})[-\/](\d{4})$/', $s, $m)) {
                    return sprintf('%04d-%02d', $m[2], $m[1]);
                }

                return $s;
            case 'bool':
                $s = mb_strtolower(trim((string) $v));

                return in_array($s, ['sí', 'si', 's', '1', 'true', 'x', 'yes'], true) ? true : (in_array($s, ['no', 'n', '0', 'false'], true) ? false : $s);
            case 'select':
                $limpio = fn ($t) => mb_strtolower(strtr(trim((string) $t), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']));
                foreach ($campo['opciones'] ?? [] as $op) {
                    if ($limpio($op) === $limpio($v)) {
                        return $op;
                    }
                }

                return trim((string) $v);
            default:
                $s = is_float($v) || is_int($v) ? sprintf('%.0f', $v) : trim((string) $v);
                if ($clave === 'ruc' || $clave === 'ruc_contraparte') {
                    return preg_replace('/\s+/', '', $s);
                }

                return $clave === 'ultimos4' && ctype_digit($s) ? str_pad($s, 4, '0', STR_PAD_LEFT) : $s;
        }
    }

    private function fecha(mixed $v, Cell $celda): ?Carbon
    {
        if (is_numeric($v)) {
            return $v > 20000 && $v < 80000 ? Carbon::instance(Date::excelToDateTimeObject((float) $v)) : null;
        }
        $s = trim((string) $v);
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'Y/m/d'] as $fmt) {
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

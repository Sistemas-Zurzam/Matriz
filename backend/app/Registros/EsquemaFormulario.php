<?php

namespace App\Registros;

/** Esquema que consume el frontend para armar tablas y formularios sin duplicar las reglas del servidor. */
final class EsquemaFormulario
{
    /** Tipo de control de formulario y opciones, deducidos de las reglas de validación. */
    public static function campo(string $clave, array $reglas): array
    {
        $tipo = 'texto';
        $opciones = null;
        foreach ($reglas as $r) {
            if ($r instanceof \Illuminate\Validation\Rules\In) {
                $tipo = 'select';
                $opciones = str_getcsv(substr((string) $r, 3), ',', '"', '');
            } elseif (is_string($r)) {
                $tipo = match (true) {
                    str_starts_with($r, 'exists:empresas') => 'empresa',
                    str_starts_with($r, 'exists:marcas') => 'marca',
                    str_starts_with($r, 'exists:cuentas') => 'cuenta',
                    str_ends_with($r, ',tipo,departamento') => 'departamento',
                    str_ends_with($r, ',tipo,centro_costo') => 'centro_costo',
                    $r === 'numeric' => 'numero',
                    $r === 'integer' => in_array($tipo, ['empresa', 'marca', 'cuenta', 'departamento', 'centro_costo'], true) ? $tipo : 'entero',
                    $r === 'date' => 'fecha',
                    $r === 'boolean' => 'bool',
                    str_starts_with($r, 'regex:') => 'periodo',
                    default => $tipo,
                };
            }
        }
        if (in_array($clave, ['observaciones', 'descripcion', 'servicios_presta', 'servicios_recibe', 'licencias_permisos', 'contratos_empresariales'], true)) {
            $tipo = 'largo';
        }

        return [
            'clave' => $clave, 'etiqueta' => Presentacion::etiqueta($clave), 'tipo' => $tipo,
            'requerido' => in_array('required', array_filter($reglas, 'is_string'), true), 'opciones' => $opciones,
        ];
    }

    /** Esquema que consume el frontend para armar tablas y formularios sin duplicar reglas. */
    public static function esquema(\App\Models\User $usuario): array
    {
        $salida = [];
        foreach (Recursos::recursos() as $nombre => $def) {
            if (! Permisos::puede($usuario, $nombre, 'ver')) {
                continue;
            }
            $campos = [];
            foreach ($def['reglas'] as $clave => $reglas) {
                $campos[] = self::campo($clave, $reglas) + ['seccion' => Presentacion::seccion($nombre, $clave)];
            }
            // Las secciones siguen el orden definido, no el orden de las columnas.
            $orden = Presentacion::ordenSecciones($nombre);
            usort($campos, fn ($a, $b) => array_search($a['seccion'], $orden, true) <=> array_search($b['seccion'], $orden, true));
            $salida[$nombre] = [
                'titulo' => Recursos::TITULOS[$nombre], 'acciones' => Permisos::acciones($usuario, $nombre), 'valida' => empty($def['sin_validacion']),
                'campos' => $campos,
                'calculados' => collect(Presentacion::calculados($nombre))->map(fn ($e, $k) => ['clave' => $k, 'etiqueta' => $e])->values()->all(),
            ];
        }

        return $salida;
    }
}

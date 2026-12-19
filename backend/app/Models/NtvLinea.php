<?php

namespace App\Models;

/** Línea de uno de los cuatro reportes de origen de la conciliación de notas de venta. */
class NtvLinea extends Registro
{
    protected $table = 'ntv_lineas';
    protected $casts = ['datos' => 'array', 'fecha' => 'date:Y-m-d', 'fecha_aux' => 'date:Y-m-d'];
    protected $guarded = ['id', 'estado', 'creado_por', 'validado_por', 'sustento_archivo', 'sustento_nombre', 'huella'];

    public const FUENTES = ['ntv' => 'Reporte comercial', 'entregas' => 'Reporte logístico', 'pasarela' => 'Liquidaciones de pasarela', 'comprob' => 'Registro de ventas (comprobantes)'];

    public static function huella(array $d): string
    {
        return sha1(implode('|', [$d['fuente'], $d['ntv'], $d['operacion'] ?? '', $d['documento'] ?? '', $d['fecha'] ?? '', $d['importe'] ?? '', $d['estado_fuente'] ?? '', $d['tipo'] ?? '']));
    }
}

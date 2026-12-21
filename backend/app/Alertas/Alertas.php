<?php

namespace App\Alertas;

use App\Models\Alerta;

/** Abre alertas sin duplicarlas: una alerta abierta por (tipo, clave). Lo usan «Observar» y, después, la conciliación de NTV. */
final class Alertas
{
    /** @param array{empresa_id?:?int,titulo:string,descripcion?:?string,origen_recurso?:?string,origen_id?:?int,ntv?:?string,importe?:?float,prioridad?:string,responsable_id?:?int,fecha_limite?:?string,creado_por?:?int} $d */
    public static function abrir(string $tipo, string $clave, array $d): Alerta
    {
        $previa = Alerta::where('tipo', $tipo)->where('clave', $clave)->where('estado', '!=', 'Cerrada')->first();
        if ($previa) {
            return $previa;
        }
        $a = new Alerta();
        $a->fill($d + ['tipo' => $tipo, 'prioridad' => 'Media']);
        $a->forceFill(['tipo' => $tipo, 'clave' => $clave, 'estado' => 'Abierta', 'creado_por' => $d['creado_por'] ?? null])->save();

        return $a;
    }

    /** Cierra las alertas abiertas de un hecho cuando se resuelve (p. ej. el registro observado se aprueba). */
    public static function cerrarDe(string $tipo, string $clave, ?int $por): int
    {
        return Alerta::where('tipo', $tipo)->where('clave', $clave)->where('estado', '!=', 'Cerrada')
            ->update(['estado' => 'Cerrada', 'validado_por' => $por, 'updated_at' => now()]);
    }

    public static function marcarRegularizada(string $tipo, string $clave, string $referencia): int
    {
        return Alerta::where('tipo', $tipo)->where('clave', $clave)->where('estado', 'Abierta')
            ->update(['estado' => 'Con evidencia', 'referencia_evidencia' => $referencia, 'avance' => 100, 'updated_at' => now()]);
    }
}

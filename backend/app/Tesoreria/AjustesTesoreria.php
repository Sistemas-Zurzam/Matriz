<?php

namespace App\Tesoreria;

use Illuminate\Support\Facades\DB;

/** Ajustes de Tesorería que cambian sin tocar código: umbrales de prioridad de pagos observados y categorías genéricas. */
final class AjustesTesoreria
{
    public const DEFECTO = [
        'umbral_alta' => 10000,
        'umbral_media' => 3000,
        'categorias_genericas' => ['Asesorías, gestión y otros pagos', 'Otros egresos'],
        'caja_minima' => null,                // piso de caja del grupo, en soles
        'caja_minima_empresas' => [],         // piso por empresa: id => soles
    ];

    public function todos(): array
    {
        $guardado = DB::table('ajustes_tesoreria')->pluck('valor', 'clave')->map(fn ($v) => json_decode($v, true))->all();

        return array_merge(self::DEFECTO, $guardado);
    }

    public function guardar(array $datos): array
    {
        foreach ($datos as $clave => $valor) {
            DB::table('ajustes_tesoreria')->updateOrInsert(['clave' => $clave], ['valor' => json_encode($valor, JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => now()]);
        }

        return $this->todos();
    }
}

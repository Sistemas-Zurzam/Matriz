<?php

namespace App\Registros;

use App\Models\Empresa;
use App\Models\Marca;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Las marcas de una empresa viven solo en la tabla `marcas`. La ficha las muestra y recibe como una lista
 * separada por comas, y aquí se convierte en filas: se crean las nuevas y se quitan las que ya no están.
 */
final class MarcasEmpresa
{
    /** @return string[] nombres sin repetir (sin distinguir mayúsculas) y sin vacíos */
    public function aLista(?string $csv): array
    {
        $vistos = [];
        foreach (explode(',', (string) $csv) as $n) {
            $n = trim($n);
            if ($n !== '' && ! isset($vistos[mb_strtolower($n)])) {
                $vistos[mb_strtolower($n)] = $n;
            }
        }

        return array_values($vistos);
    }

    public function sincronizar(Empresa $e, ?string $csv): void
    {
        $nuevas = $this->aLista($csv);
        $actuales = Marca::where('empresa_id', $e->id)->get();
        $minus = array_map('mb_strtolower', $nuevas);

        foreach ($actuales as $m) {
            if (! in_array(mb_strtolower($m->nombre), $minus, true)) {
                try {
                    $m->delete();
                } catch (QueryException) {
                    // La marca ya se usa en ingresos/egresos o en dotación: no se puede quitar sin perder esa trazabilidad.
                    throw ValidationException::withMessages(['marcas' => "La marca «{$m->nombre}» ya se usa en otros registros (ingresos y egresos o dotación) y no se puede quitar."]);
                }
            }
        }
        $ya = $actuales->map(fn ($m) => mb_strtolower($m->nombre))->all();
        foreach ($nuevas as $nombre) {
            if (in_array(mb_strtolower($nombre), $ya, true)) {
                continue;
            }
            if (Marca::where('nombre', $nombre)->where('empresa_id', '!=', $e->id)->exists()) {
                throw ValidationException::withMessages(['marcas' => "La marca «{$nombre}» ya está registrada para otra razón social."]);
            }
            $m = new Marca(['nombre' => $nombre, 'empresa_id' => $e->id]);
            $m->creado_por = $e->creado_por;
            $m->save();
        }
        $e->unsetRelation('marcasLista');
    }
}

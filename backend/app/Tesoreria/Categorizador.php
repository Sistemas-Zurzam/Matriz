<?php

namespace App\Tesoreria;

use App\Models\ReglaCategoria;

/** Asigna categoría a un movimiento según el concepto del banco. Gana la regla de mayor prioridad y, a igualdad, la más específica (texto más largo). */
final class Categorizador
{
    private array $reglas;

    public function __construct()
    {
        $this->reglas = ReglaCategoria::where('activa', true)->get()->sortBy([['prioridad', 'desc']])->map(fn ($r) => [mb_strtolower(trim($r->texto)), $r->categoria, (int) $r->prioridad])
            ->sort(fn ($a, $b) => [$b[2], mb_strlen($b[0])] <=> [$a[2], mb_strlen($a[0])])->values()->all();
    }

    public function para(string $concepto): ?string
    {
        $c = mb_strtolower($concepto);
        foreach ($this->reglas as [$texto, $categoria]) {
            if ($texto !== '' && str_contains($c, $texto)) {
                return $categoria;
            }
        }

        return null;
    }
}

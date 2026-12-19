<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    //

    /** Id de un departamento del catálogo (lo crea si no existe); el área de un registro se guarda como clave. */
    protected function area(string $nombre): int
    {
        return \App\Models\ItemCatalogo::firstOrCreate(['tipo' => 'departamento', 'nombre' => $nombre])->id;
    }
}

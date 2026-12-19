<?php

namespace Tests\Feature;

use App\Registros\Recursos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Todo recurso que acepta archivo de sustento debe tener sus columnas: antes «Cuentas» fallaba al adjuntar. */
class SustentoColumnasTest extends TestCase
{
    use RefreshDatabase;

    public function test_todas_las_tablas_de_registros_guardan_el_archivo_de_sustento(): void
    {
        foreach (array_keys(Recursos::recursos()) as $recurso) {
            $tabla = (new (Recursos::get($recurso)['modelo']))->getTable();
            $this->assertTrue(Schema::hasColumns($tabla, ['sustento_archivo', 'sustento_nombre']), "La tabla $tabla no tiene las columnas del archivo de sustento");
        }
    }
}

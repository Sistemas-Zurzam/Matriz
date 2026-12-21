<?php

namespace App\Models;

/** Lo presupuestado por una empresa en un periodo. Se compara con lo ejecutado en el registro de resultados. */
class Presupuesto extends Registro
{
    protected $table = 'presupuestos';
}

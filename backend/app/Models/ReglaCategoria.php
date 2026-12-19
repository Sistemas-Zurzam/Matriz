<?php

namespace App\Models;

/** Si el concepto del banco contiene «texto», el movimiento queda en «categoria». */
class ReglaCategoria extends Registro
{
    protected $table = 'reglas_categoria';
    protected $casts = ['activa' => 'boolean'];
}

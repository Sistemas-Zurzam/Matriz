<?php

namespace App\Models;

/** Una recomendación del Contador para una empresa o para el grupo. */
class RecomendacionTributaria extends Registro
{
    protected $table = 'recomendaciones_tributarias';

    protected $casts = ['fecha_limite' => 'date:Y-m-d'];
}

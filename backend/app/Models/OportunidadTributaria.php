<?php

namespace App\Models;

/** Una oportunidad de ahorro tributario legal: situación, alternativa, sustento normativo y aprobaciones. */
class OportunidadTributaria extends Registro
{
    protected $table = 'oportunidades_tributarias';

    protected $casts = ['fecha_implementacion' => 'date:Y-m-d'];
}

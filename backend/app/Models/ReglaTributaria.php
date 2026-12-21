<?php

namespace App\Models;

/** Una regla tributaria (tasa y vigencia) que el simulador usa solo cuando el Contador la validó. */
class ReglaTributaria extends Registro
{
    public const APLICA_A = ['IGV', 'Pago a cuenta de renta', 'Renta anual'];

    protected $table = 'reglas_tributarias';

    protected $casts = ['vigente_desde' => 'date:Y-m-d', 'vigente_hasta' => 'date:Y-m-d'];
}

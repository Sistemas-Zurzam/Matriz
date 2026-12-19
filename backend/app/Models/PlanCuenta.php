<?php

namespace App\Models;

/** Cuenta del plan contable: código, nombre y cómo se clasifica en el balance o en el estado de resultados. */
class PlanCuenta extends Registro
{
    protected $table = 'plan_cuentas';

    protected $casts = ['activa' => 'boolean'];
}

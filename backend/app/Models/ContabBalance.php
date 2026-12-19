<?php

namespace App\Models;

/** Saldo de una cuenta del balance a una fecha de corte. */
class ContabBalance extends Registro
{
    protected $table = 'contab_balances';

    public const GRUPOS = ['Activo', 'Pasivo', 'Patrimonio'];

    protected $casts = ['vinculada' => 'boolean'];
}

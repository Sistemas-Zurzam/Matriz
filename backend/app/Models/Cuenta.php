<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cuenta de tesorería: banco, caja en efectivo, pasarela de pagos o página web. */
class Cuenta extends Registro
{
    protected $table = 'cuentas';
    protected $casts = ['activa' => 'boolean'];

    public const TIPOS = ['Banco', 'Efectivo', 'Pasarela', 'Página web'];

    public function saldos(): HasMany
    {
        return $this->hasMany(SaldoDiario::class);
    }
}

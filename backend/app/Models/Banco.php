<?php

namespace App\Models;

class Banco extends Registro
{
    protected $table = 'bancos';
    protected $appends = ['disponible', 'diferencia_por_conciliar'];

    public function getDisponibleAttribute(): ?string
    {
        return ($this->saldo_extracto !== null && $this->fondos_restringidos !== null)
            ? number_format($this->saldo_extracto - $this->fondos_restringidos, 2, '.', '') : null;
    }

    public function getDiferenciaPorConciliarAttribute(): ?string
    {
        return ($this->saldo_extracto !== null && $this->saldo_libros !== null)
            ? number_format($this->saldo_extracto - $this->saldo_libros, 2, '.', '') : null;
    }
}

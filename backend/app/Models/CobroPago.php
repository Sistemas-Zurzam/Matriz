<?php

namespace App\Models;

class CobroPago extends Registro
{
    protected $table = 'cobros_pagos';
    protected $appends = ['dias_atraso'];
    protected $casts = ['vinculada' => 'boolean'];

    public function getDiasAtrasoAttribute(): ?int
    {
        if (! $this->fecha_vencimiento || ! $this->fecha_corte) {
            return null;
        }

        return max(0, \Illuminate\Support\Carbon::parse($this->fecha_vencimiento)->diffInDays($this->fecha_corte, false));
    }
}

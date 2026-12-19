<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Saldo de una cuenta al cierre de un día. */
class SaldoDiario extends Registro
{
    protected $table = 'saldos_diarios';
    protected $casts = ['fecha' => 'date:Y-m-d'];
    protected $appends = ['tiene_archivo', 'cuenta_nombre'];
    protected $with = ['cuenta:id,nombre'];

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }

    public function getCuentaNombreAttribute(): ?string
    {
        return $this->cuenta?->nombre;
    }
}

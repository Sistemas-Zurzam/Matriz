<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una cuota del cronograma de un préstamo. Se paga completa o en partes; el préstamo se recalcula con ella. */
class CuotaDeuda extends Model
{
    protected $table = 'cuotas_deuda';

    protected $guarded = ['id', 'deuda_id', 'empresa_id', 'estado', 'fecha_pago', 'monto_pagado', 'referencia_pago', 'pagado_por'];

    protected $casts = ['fecha_vencimiento' => 'date:Y-m-d', 'fecha_pago' => 'date:Y-m-d'];

    protected $appends = ['total', 'saldo'];

    public function getTotalAttribute(): string
    {
        return number_format((float) $this->capital + (float) $this->interes + (float) $this->otros, 2, '.', '');
    }

    /** Lo que falta pagar de esta cuota. */
    public function getSaldoAttribute(): string
    {
        return number_format(max(0, (float) $this->total - (float) $this->monto_pagado), 2, '.', '');
    }

    public function deuda(): BelongsTo
    {
        return $this->belongsTo(Deuda::class);
    }

    public function pagador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pagado_por')->select(['id', 'name']);
    }
}

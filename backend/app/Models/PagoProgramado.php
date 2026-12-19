<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pago que Tesorería propone para una fecha. Pasa por una o dos aprobaciones antes de pagarse. */
class PagoProgramado extends Registro
{
    protected $table = 'pagos_programados';

    protected $casts = ['fecha_programada' => 'date:Y-m-d', 'pagado_en' => 'date:Y-m-d', 'aprobado_1_en' => 'datetime', 'aprobado_2_en' => 'datetime'];

    protected $guarded = ['id', 'estado', 'creado_por', 'validado_por', 'sustento_archivo', 'sustento_nombre', 'aprobado_1_por', 'aprobado_1_en', 'aprobado_2_por', 'aprobado_2_en', 'motivo_rechazo', 'pagado_en', 'referencia_pago'];

    public const ESTADOS_PAGO = ['Propuesto', 'Primera aprobación', 'Autorizado', 'Pagado', 'Rechazado'];

    /** Solo se edita o elimina mientras sigue Propuesto: después lo deciden quienes aprueban. */
    public function estaBloqueado(): bool
    {
        return $this->estado !== 'Propuesto';
    }

    public function primeraAprobacion(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_1_por')->select(['id', 'name']);
    }

    public function segundaAprobacion(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_2_por')->select(['id', 'name']);
    }
}

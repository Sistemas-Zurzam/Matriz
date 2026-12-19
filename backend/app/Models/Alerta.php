<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Alerta / plan de acción: algo que alguien debe regularizar, con fecha límite, evidencia y validación de Gerencia. */
class Alerta extends Registro
{
    protected $table = 'alertas';
    protected $casts = ['fecha_limite' => 'date:Y-m-d', 'importe' => 'decimal:2'];

    public const ESTADOS = ['Abierta', 'Con evidencia', 'Cerrada'];
    public const PRIORIDADES = ['Alta', 'Media', 'Baja'];

    protected $appends = ['tiene_archivo', 'vencida'];

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id')->select(['id', 'name']);
    }

    public function getVencidaAttribute(): bool
    {
        return $this->estado !== 'Cerrada' && $this->fecha_limite && $this->fecha_limite->isPast() && ! $this->fecha_limite->isToday();
    }

    public function estaBloqueado(): bool
    {
        return $this->estado === 'Cerrada';
    }

    public function esValidado(): bool
    {
        return $this->estado === 'Cerrada';
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Alerta / plan de acción: algo que alguien debe regularizar, con fecha límite, evidencia y validación de Gerencia. */
class Alerta extends Registro
{
    protected $table = 'alertas';

    protected $casts = ['fecha_limite' => 'date:Y-m-d', 'importe' => 'decimal:2', 'avance' => 'integer', 'observada' => 'boolean'];

    public const ESTADOS = ['Abierta', 'Con evidencia', 'Cerrada'];

    public const PRIORIDADES = ['Crítica', 'Alta', 'Media', 'Baja'];

    /** Estados del plan de acción, tal como los ve el usuario. «Vencido» reemplaza al estado si no está validado y la fecha límite pasó. */
    public const ESTADOS_PLAN = ['Pendiente', 'En ejecución', 'En revisión', 'Observado', 'Subsanado', 'Validado', 'Vencido'];

    protected $appends = ['tiene_archivo', 'vencida', 'estado_plan'];

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id')->select(['id', 'name']);
    }

    public function getVencidaAttribute(): bool
    {
        return $this->estado !== 'Cerrada' && $this->fecha_limite && $this->fecha_limite->isPast() && ! $this->fecha_limite->isToday();
    }

    public function getEstadoPlanAttribute(): string
    {
        if ($this->estado === 'Cerrada') {
            return 'Validado';
        }
        if ($this->vencida) {
            return 'Vencido';
        }

        return match (true) {
            $this->estado === 'Con evidencia' => $this->observada ? 'Subsanado' : 'En revisión',
            $this->motivo_rechazo !== null => 'Observado',
            (int) $this->avance > 0 => 'En ejecución',
            default => 'Pendiente',
        };
    }

    /** Filtra por estado del plan; debe coincidir con {@see getEstadoPlanAttribute()}. */
    public function scopeEstadoPlan($q, string $estado)
    {
        $hoy = now()->toDateString();
        $vencida = fn ($x) => $x->where('estado', '!=', 'Cerrada')->whereDate('fecha_limite', '<', $hoy);
        $noVencida = fn ($x) => $x->where(fn ($w) => $w->whereNull('fecha_limite')->orWhereDate('fecha_limite', '>=', $hoy));

        return match ($estado) {
            'Validado' => $q->where('estado', 'Cerrada'),
            'Vencido' => $vencida($q),
            'Pendiente' => $noVencida($q->where('estado', 'Abierta')->whereNull('motivo_rechazo')->where('avance', 0)),
            'En ejecución' => $noVencida($q->where('estado', 'Abierta')->whereNull('motivo_rechazo')->where('avance', '>', 0)),
            'Observado' => $noVencida($q->where('estado', 'Abierta')->whereNotNull('motivo_rechazo')),
            'En revisión' => $noVencida($q->where('estado', 'Con evidencia')->where('observada', false)),
            'Subsanado' => $noVencida($q->where('estado', 'Con evidencia')->where('observada', true)),
            default => $q,
        };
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

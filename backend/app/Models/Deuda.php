<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Deuda extends Registro
{
    protected $table = 'deudas';

    protected $appends = ['interes_mensual'];

    public function getInteresMensualAttribute(): ?string
    {
        return ($this->capital_pendiente !== null && $this->tasa !== null)
            ? number_format($this->capital_pendiente * $this->tasa / 100 / 12, 2, '.', '') : null;
    }

    public function cuotas(): HasMany
    {
        return $this->hasMany(CuotaDeuda::class)->orderBy('numero');
    }

    /**
     * Si el préstamo tiene cronograma, sus datos de resumen salen de él: capital pendiente, cuotas que faltan,
     * próxima cuota y estado. Lo no pagado se considera pendiente (una cuota pagada en parte sigue pendiente).
     */
    public function sincronizarConCronograma(?string $hoy = null): void
    {
        $cuotas = $this->cuotas()->get();
        if ($cuotas->isEmpty()) {
            return;
        }
        $hoy ??= now()->toDateString();
        $pend = $cuotas->where('estado', '!=', 'Pagada')->values();
        $proxima = $pend->first();
        $estado = $pend->isEmpty() ? 'Cancelado' : ($pend->contains(fn ($c) => $c->fecha_vencimiento->toDateString() < $hoy) ? 'Atrasado'
            : (in_array($this->estado_deuda, ['Refinanciado'], true) ? 'Refinanciado' : 'Al día'));
        $this->forceFill([
            'capital_pendiente' => number_format($pend->sum(fn ($c) => (float) $c->capital), 2, '.', ''),
            'cuotas_pendientes' => $pend->count(),
            'proximo_vencimiento' => $proxima?->fecha_vencimiento->toDateString(),
            'cuota' => $proxima?->total,
            'estado_deuda' => $estado,
            'fecha_corte' => $hoy,
        ])->save();
    }
}

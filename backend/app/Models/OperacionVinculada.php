<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una operación entre dos empresas del grupo: la prestadora (origen) factura a la receptora (destino). */
class OperacionVinculada extends Registro
{
    public const TIPOS = ['Servicio', 'Venta de bienes', 'Préstamo', 'Aporte', 'Reembolso', 'Otro'];

    public const ESTADOS_PAGO = ['Pagado', 'Pendiente', 'Parcial'];

    protected $table = 'operaciones_vinculadas';

    protected $casts = ['fecha_documento' => 'date:Y-m-d'];

    protected $appends = ['tiene_archivo', 'total', 'margen'];

    public function empresa(): never
    {
        throw new \LogicException('Use empresaOrigen / empresaDestino.');
    }

    public function empresaOrigen(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_origen_id');
    }

    public function empresaDestino(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'empresa_destino_id');
    }

    /** Base + IGV, solo si ambos están registrados. */
    public function getTotalAttribute(): ?string
    {
        return static::sumaCompleta([$this->base_imponible, $this->igv]);
    }

    /** Precio facturado (base imponible) − costo real, solo si ambos están registrados. */
    public function getMargenAttribute(): ?string
    {
        return ($this->base_imponible !== null && $this->costo_real !== null) ? number_format((float) $this->base_imponible - (float) $this->costo_real, 2, '.', '') : null;
    }
}

<?php

namespace App\Models;

/** Una obligación tributaria de una empresa en un periodo: lo determinado, lo pagado y lo que queda por pagar. */
class Tributo extends Registro
{
    protected $table = 'tributos';

    public const TRIBUTOS = ['IGV', 'Renta — pago a cuenta', 'Renta — regularización anual', 'Retenciones', 'Detracciones', 'ITAN', 'Otros'];

    public const ESTADOS_DECLARACION = ['Pendiente', 'Presentada', 'Rectificada'];

    protected $casts = ['fraccionamiento' => 'boolean', 'fecha_vencimiento' => 'date:Y-m-d', 'fecha_presentacion' => 'date:Y-m-d'];

    protected $appends = ['tiene_archivo', 'saldo_por_pagar'];

    /** Determinado − crédito fiscal − pagado. Negativo = saldo a favor. */
    public function getSaldoPorPagarAttribute(): string
    {
        return number_format((float) $this->determinado - (float) $this->credito_fiscal - (float) $this->pagado, 2, '.', '');
    }
}

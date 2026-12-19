<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una línea del extracto del banco. Importe positivo = ingreso, negativo = egreso. */
class MovimientoBancario extends Registro
{
    protected $table = 'movimientos_bancarios';
    protected $casts = ['fecha' => 'date:Y-m-d'];

    public const CATEGORIAS_INGRESO = ['Ventas / cobranzas', 'Cobranzas PLIN / QR', 'Intereses ganados', 'Préstamos recibidos', 'Transferencias internas', 'Otros ingresos'];
    public const CATEGORIAS_EGRESO = ['Proveedores', 'Planilla', 'Tributos', 'Servicios', 'Gastos bancarios', 'Pago de préstamos', 'Transferencias internas', 'Asesorías, gestión y otros pagos', 'Otros egresos'];

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una línea del registro de resultados: periodo, cuenta contable, marca o centro de costo e importe sin IGV recuperable. */
class ContabResultado extends Registro
{
    protected $table = 'contab_resultados';

    public const CLASIFICACIONES = ['Ingreso', 'Costo directo', 'Gasto operativo', 'Gasto financiero', 'Otros ingresos', 'Otros gastos', 'Impuesto a la renta'];

    protected $casts = ['vinculada' => 'boolean'];

    protected $appends = ['tiene_archivo', 'marca', 'centro_costo'];

    protected $with = ['marcaRef:id,nombre', 'centroCostoRef:id,nombre'];

    protected $hidden = ['sustento_archivo', 'marcaRef', 'centroCostoRef'];

    public function marcaRef(): BelongsTo
    {
        return $this->belongsTo(Marca::class, 'marca_id');
    }

    public function centroCostoRef(): BelongsTo
    {
        return $this->belongsTo(ItemCatalogo::class, 'centro_costo_id');
    }

    /** Nombres de solo lectura para tablas y exportes; lo que se guarda es la clave. */
    public function getMarcaAttribute(): ?string
    {
        return $this->marcaRef?->nombre;
    }

    public function getCentroCostoAttribute(): ?string
    {
        return $this->centroCostoRef?->nombre;
    }
}

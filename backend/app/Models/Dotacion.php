<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Dotacion extends Registro
{
    protected $table = 'dotacion';
    protected $appends = ['tiene_archivo', 'costo_total', 'costo_por_persona', 'area', 'marca'];
    protected $with = ['areaRef:id,nombre', 'marcaRef:id,nombre'];
    protected $hidden = ['sustento_archivo', 'areaRef', 'marcaRef'];

    public function areaRef(): BelongsTo
    {
        return $this->belongsTo(ItemCatalogo::class, 'area_id');
    }

    public function marcaRef(): BelongsTo
    {
        return $this->belongsTo(Marca::class, 'marca_id');
    }

    /** Nombres de solo lectura para tablas y exportes; lo que se guarda es la clave. */
    public function getAreaAttribute(): ?string
    {
        return $this->areaRef?->nombre;
    }

    public function getMarcaAttribute(): ?string
    {
        return $this->marcaRef?->nombre;
    }

    public function getCostoTotalAttribute(): ?string
    {
        return static::sumaCompleta([$this->remuneracion, $this->aportes, $this->provision, $this->otros]);
    }

    public function getCostoPorPersonaAttribute(): ?string
    {
        $c = $this->costo_total;

        return ($c !== null && $this->personas > 0) ? number_format($c / $this->personas, 2, '.', '') : null;
    }
}

<?php

namespace App\Models;

use App\Registros\MarcasEmpresa;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Empresa extends Registro
{
    protected $table = 'empresas';

    protected $with = ['marcasLista'];

    protected $appends = ['tiene_archivo', 'marcas'];

    public static array $virtuales = ['marcas'];

    private bool $marcasEnviadas = false;

    private ?string $marcasTexto = null;

    protected static function booted(): void
    {
        // Las marcas se guardan en su tabla cuando se guarda la empresa, venga la orden de donde venga.
        static::saved(function (Empresa $e) {
            if ($e->marcasEnviadas) {
                $e->marcasEnviadas = false;
                app(MarcasEmpresa::class)->sincronizar($e, $e->marcasTexto);
            }
        });
    }

    public function empresa(): never
    {
        throw new \LogicException('Empresa no pertenece a otra empresa.');
    }

    public function marcasLista(): HasMany
    {
        return $this->hasMany(Marca::class)->orderBy('id');
    }

    /** Marcas como texto separado por comas (para la ficha, el Excel y la búsqueda). */
    public function getMarcasAttribute(): ?string
    {
        return $this->marcasLista->pluck('nombre')->implode(', ') ?: null;
    }

    public function setMarcasAttribute(?string $texto): void
    {
        $this->marcasEnviadas = true;
        $this->marcasTexto = $texto;
    }
}

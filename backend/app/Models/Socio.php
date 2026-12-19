<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Participación de un socio en una empresa. El socio es una persona (`personas`) o, si es otra empresa del grupo, `socio_empresa_id`.
 * `socio` y `tipo_persona` se aceptan y se devuelven como nombre y tipo, pero no son columnas: se resuelven contra `personas`.
 */
class Socio extends Registro
{
    protected $table = 'socios';

    protected $with = ['persona', 'empresaSocia:id,razon_social'];

    protected $appends = ['tiene_archivo', 'socio', 'tipo_persona'];

    protected $hidden = ['sustento_archivo', 'persona', 'empresaSocia'];

    public static array $virtuales = ['socio', 'tipo_persona'];

    private ?string $nombrePendiente = null;

    private ?string $tipoPendiente = null;

    /** Verdadero si al guardar se creó una persona nueva (la importación lo usa para poder revertir el lote). */
    public bool $personaNueva = false;

    protected static function booted(): void
    {
        static::saving(function (Socio $s) {
            if ($s->socio_empresa_id) {
                $s->persona_id = null;                 // un socio es una persona o una empresa del grupo, no ambos
            } elseif ($s->nombrePendiente !== null || $s->tipoPendiente !== null) {
                $nombre = $s->nombrePendiente ?? $s->persona?->nombre;
                if ($nombre !== null && $nombre !== '') {
                    $p = Persona::resolver($nombre, $s->tipoPendiente ?? $s->persona?->tipo_persona, $s->creado_por);
                    $s->personaNueva = $p->wasRecentlyCreated;
                    $s->persona_id = $p->id;
                    $s->setRelation('persona', $p);
                }
            }
            $s->nombrePendiente = $s->tipoPendiente = null;
        });
    }

    /** Filtra por el nombre del socio (de la persona o de la empresa del grupo), sin distinguir mayúsculas. */
    public function scopeLlamado(Builder $q, string $nombre): void
    {
        $n = mb_strtolower(trim($nombre));
        $q->where(fn ($w) => $w->whereHas('persona', fn ($x) => $x->whereRaw('LOWER(nombre) = ?', [$n]))
            ->orWhereHas('empresaSocia', fn ($x) => $x->whereRaw('LOWER(razon_social) = ?', [$n])));
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    public function empresaSocia(): BelongsTo
    {
        return $this->belongsTo(Empresa::class, 'socio_empresa_id');
    }

    public function getSocioAttribute(): ?string
    {
        return $this->empresaSocia?->razon_social ?? $this->persona?->nombre ?? $this->nombrePendiente;
    }

    public function getTipoPersonaAttribute(): ?string
    {
        return $this->socio_empresa_id ? 'Jurídica' : ($this->persona?->tipo_persona ?? $this->tipoPendiente);
    }

    public function setSocioAttribute(?string $v): void
    {
        $this->nombrePendiente = $v === null ? null : trim($v);
    }

    public function setTipoPersonaAttribute(?string $v): void
    {
        $this->tipoPendiente = $v === '' ? null : $v;
    }
}

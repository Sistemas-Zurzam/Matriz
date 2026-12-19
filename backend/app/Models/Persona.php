<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/** Persona (natural o jurídica externa) que figura como socia o accionista. Una sola fila por persona, aunque esté en varias empresas. */
class Persona extends Registro
{
    protected $table = 'personas';

    public function participaciones(): HasMany
    {
        return $this->hasMany(Socio::class);
    }

    /**
     * La persona que corresponde a este nombre: se reutiliza si ya existe (sin distinguir mayúsculas) y se crea si no.
     * El tipo solo distingue cuando ambos lo indican (un «Juan Pérez» natural y una «Juan Pérez» jurídica son dos).
     */
    public static function resolver(string $nombre, ?string $tipo = null, ?int $creadoPor = null): self
    {
        $nombre = trim(preg_replace('/\s+/', ' ', $nombre));
        $p = static::whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])
            ->when($tipo, fn ($q) => $q->where(fn ($w) => $w->where('tipo_persona', $tipo)->orWhereNull('tipo_persona')))
            ->orderByRaw('tipo_persona IS NULL')->first();
        if ($p) {
            if ($tipo && $p->tipo_persona === null) {
                $p->forceFill(['tipo_persona' => $tipo])->save();
            }

            return $p;
        }
        $p = new static(['nombre' => $nombre, 'tipo_persona' => $tipo]);
        $p->creado_por = $creadoPor;
        $p->save();

        return $p;
    }
}

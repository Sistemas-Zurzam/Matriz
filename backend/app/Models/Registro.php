<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Base de todos los registros de la Matriz Maestra: estado, sustento y autoría. */
abstract class Registro extends Model
{
    protected $guarded = ['id', 'estado', 'creado_por', 'validado_por', 'sustento_archivo', 'sustento_nombre'];

    protected $hidden = ['sustento_archivo'];

    /** Campos que el recurso acepta pero que no son columna de su tabla (ver Empresa::marcas). */
    public static array $virtuales = [];

    protected $appends = ['tiene_archivo'];

    public function getTieneArchivoAttribute(): bool
    {
        return ! empty($this->attributes['sustento_archivo'] ?? null);
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por')->select(['id', 'name']);
    }

    public function validador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validado_por')->select(['id', 'name']);
    }

    /** Estados del flujo común de un registro (el área registra, otra persona revisa, Gerencia valida). */
    public const ESTADOS = ['Registrado', 'En revisión', 'Observado', 'Aprobado', 'Validado', 'Cerrado'];

    public function esValidado(): bool
    {
        return in_array($this->estado, ['Validado', 'Cerrado'], true);
    }

    /** Solo se edita (o elimina) en Registrado u Observado; después queda en manos de quien revisa. */
    public function estaBloqueado(): bool
    {
        return ! in_array($this->estado, ['Registrado', 'Observado'], true);
    }

    /** Suma solo si TODOS los componentes están registrados; no se asume cero. */
    protected static function sumaCompleta(array $v): ?string
    {
        foreach ($v as $x) {
            if ($x === null || $x === '') {
                return null;
            }
        }

        return number_format(array_sum(array_map('floatval', $v)), 2, '.', '');
    }
}

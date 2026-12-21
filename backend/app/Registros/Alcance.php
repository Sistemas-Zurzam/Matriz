<?php

namespace App\Registros;

use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * Alcance por empresa. Gerencia ve todo. Otro usuario con empresas asignadas solo ve y registra
 * lo de esas empresas; sin empresas asignadas ve todas (comportamiento por rol, como hasta ahora).
 */
final class Alcance
{
    /** @return int[]|null null = sin restricción */
    public static function ids(?User $u): ?array
    {
        if (! $u || $u->role === 'gerencia') {
            return null;
        }
        $ids = $u->empresasAsignadas()->pluck('empresas.id')->map(fn ($x) => (int) $x)->all();

        return $ids ?: null;
    }

    /** Restringe una consulta de un recurso a las empresas del usuario. */
    public static function aplicar(Builder $q, string $recurso, ?User $u): Builder
    {
        $ids = self::ids($u);
        if ($ids === null) {
            return $q;
        }
        if ($recurso === 'empresas') {
            return $q->whereIn('id', $ids);
        }
        if (in_array($recurso, ['transferencias-internas', 'operaciones-vinculadas'], true)) {
            return $q->where(fn ($w) => $w->whereIn('empresa_origen_id', $ids)->orWhereIn('empresa_destino_id', $ids));
        }
        if ($recurso === 'ntv-lineas') {
            return $q->where(fn ($w) => $w->whereIn('empresa_id', $ids)->orWhereNull('empresa_id'));
        }
        if ($recurso === 'alertas') {
            return $q->where(fn ($w) => $w->whereIn('empresa_id', $ids)->orWhereNull('empresa_id')->orWhere('responsable_id', $u->id));
        }
        if (in_array($recurso, ['catalogos', 'personas', 'reglas-categoria', 'plan-cuentas'], true)) {
            return $q;
        }

        return $q->whereIn('empresa_id', $ids);
    }

    /** ¿Puede el usuario registrar con estas empresas? */
    public static function permiteEmpresas(?User $u, array $empresaIds): bool
    {
        $ids = self::ids($u);

        return $ids === null || collect($empresaIds)->filter()->every(fn ($x) => in_array((int) $x, $ids, true));
    }
}

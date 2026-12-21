<?php

namespace App\RecursosHumanos;

use App\Models\Dotacion;
use App\Models\RhObligacion;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Resumen agregado de Recursos Humanos: costo laboral y personas por empresa, departamento y modalidad, y obligaciones laborales.
 * Solo datos agregados: ni datos personales ni nominales. Una fila sin todos sus importes cuenta como incompleta, nunca como cero.
 */
final class ResumenRecursosHumanos
{
    public const DIAS_PROXIMOS = 60;

    /** @return array<string, mixed> */
    public function generar(User $u, int $anio, ?string $mes = null): array
    {
        $filas = Alcance::aplicar(Dotacion::query(), 'dotacion', $u)->with('empresa:id,razon_social')
            ->where('periodo', 'like', $anio.'-%')
            ->when($mes, fn ($q) => $q->where('periodo', $anio.'-'.$mes))
            ->get();

        $ultimo = $filas->max('periodo');
        $delUltimo = $filas->where('periodo', $ultimo);
        $incompletas = $filas->filter(fn ($r) => $r->costo_total === null);

        $obligaciones = Permisos::puede($u, 'rh-obligaciones', 'ver') ? $this->obligaciones($u) : null;

        return [
            'anio' => $anio, 'mes' => $mes, 'ultimo_periodo' => $ultimo,
            'estado' => $filas->isNotEmpty() && $filas->every(fn ($r) => $r->esValidado()) ? 'Validado' : 'Preliminar',
            'totales' => [
                'costo' => round($filas->sum(fn ($r) => (float) $r->costo_total), 2),
                'incompletas' => $incompletas->count(),
                'personas' => (int) $delUltimo->sum('personas'),
                'planilla' => (int) $delUltimo->where('modalidad', 'Planilla')->sum('personas'),
                'terceros' => (int) $delUltimo->whereIn('modalidad', ['Honorarios', 'Tercero'])->sum('personas'),
                'por_verificar' => (int) $delUltimo->where('modalidad', 'Por verificar')->sum('personas'),
            ],
            'por_empresa' => $this->agrupar($filas, fn ($r) => $r->empresa?->razon_social ?? '—', $ultimo),
            'por_departamento' => $this->agrupar($filas, fn ($r) => $r->area ?? 'Sin departamento', $ultimo),
            'por_modalidad' => $this->agrupar($filas, fn ($r) => $r->modalidad, $ultimo),
            'mensual' => $filas->groupBy('periodo')->sortKeys()->map(fn ($g, $p) => ['periodo' => $p, 'costo' => round($g->sum(fn ($r) => (float) $r->costo_total), 2), 'incompletas' => $g->filter(fn ($r) => $r->costo_total === null)->count()])->values(),
            'obligaciones' => $obligaciones,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function agrupar(Collection $filas, callable $clave, ?string $ultimo): array
    {
        return $filas->groupBy($clave)->map(fn (Collection $g, $k) => [
            'grupo' => (string) $k,
            'personas' => (int) $g->where('periodo', $ultimo)->sum('personas'),
            'costo' => round($g->sum(fn ($r) => (float) $r->costo_total), 2),
            'incompletas' => $g->filter(fn ($r) => $r->costo_total === null)->count(),
        ])->sortByDesc('costo')->values()->all();
    }

    /**
     * Obligaciones laborales sin atender: las críticas y las que vencen pronto o ya vencieron.
     *
     * @return array<string, mixed>
     */
    private function obligaciones(User $u): array
    {
        $hoy = Carbon::today();
        $pendientes = Alcance::aplicar(RhObligacion::query(), 'rh-obligaciones', $u)->with('empresa:id,razon_social')
            ->where(fn ($q) => $q->whereNull('estado_caso')->orWhere('estado_caso', '!=', 'Atendido'))->get();

        $lista = $pendientes->filter(fn ($o) => $o->prioridad === 'Crítica' || ($o->vencimiento && Carbon::parse($o->vencimiento)->diffInDays($hoy, false) >= -self::DIAS_PROXIMOS))
            ->map(function ($o) use ($hoy) {
                $dias = $o->vencimiento ? (int) $hoy->diffInDays(Carbon::parse($o->vencimiento), false) : null;

                return ['id' => $o->id, 'empresa' => $o->empresa?->razon_social ?? '—', 'categoria' => $o->categoria, 'caso' => $o->caso, 'prioridad' => $o->prioridad,
                    'monto' => $o->monto !== null ? (float) $o->monto : null, 'vence' => $o->vencimiento ? Carbon::parse($o->vencimiento)->toDateString() : null, 'dias' => $dias];
            })->sortBy(fn ($o) => $o['dias'] ?? PHP_INT_MAX)->values()->all();

        return ['pendientes' => $pendientes->count(), 'criticas' => $pendientes->where('prioridad', 'Crítica')->count(), 'lista' => $lista];
    }
}

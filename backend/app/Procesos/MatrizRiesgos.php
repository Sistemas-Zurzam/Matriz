<?php

namespace App\Procesos;

use App\Models\Riesgo;
use App\Models\User;
use App\Registros\Alcance;

/** Mapa de calor de riesgos (probabilidad × impacto). Los riesgos mitigados no se cuentan. */
final class MatrizRiesgos
{
    /** @return array<string, mixed> */
    public function generar(User $u, ?int $empresaId = null): array
    {
        $riesgos = Alcance::aplicar(Riesgo::query(), 'riesgos', $u)->with('empresa:id,razon_social')
            ->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))->where('estado_riesgo', '!=', 'Mitigado')->get();

        $celdas = [];
        foreach ($riesgos->groupBy(fn ($r) => $r->probabilidad_riesgo.'|'.$r->impacto_riesgo) as $clave => $g) {
            [$p, $i] = explode('|', $clave);
            $celdas[] = ['probabilidad' => (int) $p, 'impacto' => (int) $i, 'nivel' => Riesgo::nivelDe((int) $p, (int) $i), 'cantidad' => $g->count(),
                'riesgos' => $g->map(fn ($r) => ['id' => $r->id, 'riesgo' => $r->riesgo_identificado, 'empresa' => $r->empresa?->razon_social ?? '—', 'estado' => $r->estado_riesgo])->values()->all()];
        }
        $porNivel = $riesgos->groupBy('nivel_riesgo')->map->count();

        return [
            'celdas' => $celdas,
            'abiertos' => $riesgos->count(),
            'niveles' => ['Crítico' => (int) ($porNivel['Crítico'] ?? 0), 'Alto' => (int) ($porNivel['Alto'] ?? 0), 'Medio' => (int) ($porNivel['Medio'] ?? 0), 'Bajo' => (int) ($porNivel['Bajo'] ?? 0)],
            'sin_verificar' => $riesgos->where('validacion_cumplimiento', 'Pendiente')->count(),
        ];
    }
}

<?php

namespace App\Legal;

use App\Models\ChecklistLegal;
use App\Models\Empresa;
use App\Models\ExpedienteLegal;
use App\Models\User;
use App\Registros\Alcance;
use Illuminate\Support\Carbon;

/**
 * Resumen de Legal y contingencias: expedientes abiertos, impacto y provisión que fijó el profesional, plazos próximos
 * y el checklist de cumplimiento. El sistema no evalúa probabilidades ni califica el cumplimiento.
 */
final class ResumenLegal
{
    public const DIAS_PROXIMOS = 60;

    /** @return array<string, mixed> */
    public function generar(User $u, ?int $empresaId = null): array
    {
        $hoy = Carbon::today();
        $abiertos = Alcance::aplicar(ExpedienteLegal::query(), 'legal', $u)->with('empresa:id,razon_social')
            ->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))
            ->where('estado_expediente', '!=', 'Cerrado')->get();

        $plazos = $abiertos->filter(fn ($e) => $e->plazo && $hoy->diffInDays($e->plazo, false) <= self::DIAS_PROXIMOS)
            ->map(fn ($e) => ['id' => $e->id, 'codigo' => $e->codigo_expediente, 'empresa' => $e->empresa?->razon_social ?? '—', 'tipo' => $e->tipo_caso,
                'plazo' => $e->plazo->toDateString(), 'dias' => (int) $hoy->diffInDays($e->plazo, false), 'actuacion' => $e->actuacion,
                'impacto' => $e->impacto !== null ? (float) $e->impacto : null])
            ->sortBy('dias')->values()->all();

        return [
            'hoy' => $hoy->toDateString(),
            'abiertos' => $abiertos->count(),
            'impacto' => round($abiertos->sum('impacto'), 2),
            'sin_impacto' => $abiertos->whereNull('impacto')->count(),
            'provisionado' => round($abiertos->sum('provision_contable'), 2),
            'sin_evaluar' => $abiertos->where('probabilidad', 'Por evaluar')->count(),
            'plazos' => $plazos,
            'checklist' => $this->checklist($u, $empresaId),
        ];
    }

    /** @return array<string, mixed> */
    private function checklist(User $u, ?int $empresaId): array
    {
        $empresas = Alcance::aplicar(Empresa::query(), 'empresas', $u)->when($empresaId, fn ($q) => $q->whereKey($empresaId))
            ->orderBy('razon_social')->get(['id', 'razon_social']);
        $respuestas = ChecklistLegal::whereIn('empresa_id', $empresas->pluck('id'))->get()->keyBy(fn ($c) => $c->empresa_id.'|'.$c->requisito);

        return [
            'empresas' => $empresas->map(fn ($e) => ['id' => $e->id, 'nombre' => $e->razon_social])->values()->all(),
            'respuestas_posibles' => ChecklistLegal::RESPUESTAS,
            'requisitos' => array_map(fn ($r) => [
                'requisito' => $r,
                'respuestas' => $empresas->mapWithKeys(fn ($e) => [$e->id => $respuestas->get($e->id.'|'.$r)?->respuesta ?? 'Por revisar'])->all(),
            ], ChecklistLegal::REQUISITOS),
        ];
    }
}

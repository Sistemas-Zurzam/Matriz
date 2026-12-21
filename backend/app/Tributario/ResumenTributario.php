<?php

namespace App\Tributario;

use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\Tributo;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Carga tributaria del año por empresa: lo determinado, lo pagado, lo que queda por pagar y lo que ya venció.
 * No calcula impuestos: resume lo que Contabilidad registró en «Obligaciones tributarias».
 */
final class ResumenTributario
{
    public const DIAS_PROXIMOS = 60;

    public const MAXIMO_VENCIMIENTOS = 15;

    /**
     * @return array<string, mixed>
     */
    public function generar(User $u, int $anio, ?int $empresaId = null): array
    {
        $hoy = Carbon::today();
        $registros = Alcance::aplicar(Tributo::query(), 'tributos', $u)
            ->where('periodo', 'like', $anio.'-%')
            ->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))
            ->get();

        $empresas = Alcance::aplicar(Empresa::query(), 'empresas', $u)
            ->when($empresaId, fn ($q) => $q->whereKey($empresaId))
            ->orderBy('razon_social')->get(['id', 'razon_social', 'regimen_tributario'])->keyBy('id');

        $verContable = Permisos::puede($u, 'contab-resultados', 'ver');
        $ingresos = $verContable ? $this->ingresos($u, $anio, $empresaId) : null;

        $filas = [];
        foreach ($registros->groupBy('empresa_id') as $id => $lista) {
            $empresa = $empresas->get($id);
            $igv = $lista->where('tributo', 'IGV')->sum('determinado');
            $renta = $lista->filter(fn ($r) => str_starts_with($r->tributo, 'Renta'))->sum('determinado');
            $ingreso = $ingresos[$id] ?? null;
            $filas[] = [
                'empresa_id' => (int) $id,
                'empresa' => $empresa?->razon_social ?? '—',
                'regimen' => $empresa?->regimen_tributario,
                'igv' => round($igv, 2),
                'renta' => round($renta, 2),
                'determinado' => round($lista->sum('determinado'), 2),
                'pagado' => round($lista->sum('pagado'), 2),
                'saldo' => round($lista->sum(fn ($r) => (float) $r->saldo_por_pagar), 2),
                'multas' => round($lista->sum('multas_intereses'), 2),
                'carga' => ($ingreso && $ingreso > 0) ? round(($igv + $renta) / $ingreso, 4) : null,
                'vencidas' => $this->pendientes($lista)->filter(fn ($r) => $r->fecha_vencimiento && $r->fecha_vencimiento->lt($hoy))->count(),
            ];
        }
        usort($filas, fn ($a, $b) => strcmp($a['empresa'], $b['empresa']));

        return [
            'anio' => $anio,
            'hoy' => $hoy->toDateString(),
            'estado' => $registros->isNotEmpty() && $registros->every(fn ($r) => $r->esValidado()) ? 'Validado' : 'Preliminar',
            'filas' => $filas,
            'totales' => [
                'determinado' => round(array_sum(array_column($filas, 'determinado')), 2),
                'pagado' => round(array_sum(array_column($filas, 'pagado')), 2),
                'saldo' => round(array_sum(array_column($filas, 'saldo')), 2),
                'multas' => round(array_sum(array_column($filas, 'multas')), 2),
                'vencidas' => array_sum(array_column($filas, 'vencidas')),
            ],
            'sin_datos' => $empresas->except(array_column($filas, 'empresa_id'))->pluck('razon_social')->values()->all(),
            'vencimientos' => $this->vencimientos($registros, $empresas, $hoy),
            'sin_sustento' => $verContable ? $this->gastosSinSustento($u, $anio, $empresaId) : null,
        ];
    }

    /** @return Collection<int, Tributo> */
    private function pendientes($lista)
    {
        return $lista->where('estado_declaracion', 'Pendiente');
    }

    /**
     * Pendientes vencidos o por vencer en los próximos días, de la fecha más antigua a la más reciente.
     *
     * @return list<array<string, mixed>>
     */
    private function vencimientos($registros, $empresas, Carbon $hoy): array
    {
        $limite = $hoy->copy()->addDays(self::DIAS_PROXIMOS);

        return $this->pendientes($registros)
            ->filter(fn ($r) => $r->fecha_vencimiento && $r->fecha_vencimiento->lte($limite))
            ->sortBy(fn ($r) => $r->fecha_vencimiento->timestamp)
            ->take(self::MAXIMO_VENCIMIENTOS)
            ->map(fn ($r) => [
                'id' => $r->id,
                'empresa' => $empresas->get($r->empresa_id)?->razon_social ?? '—',
                'tributo' => $r->tributo,
                'periodo' => $r->periodo,
                'vence' => $r->fecha_vencimiento->toDateString(),
                'dias' => (int) $hoy->diffInDays($r->fecha_vencimiento, false),
                'importe' => round((float) $r->saldo_por_pagar, 2),
            ])->values()->all();
    }

    /** @return array<int, float> ingresos del año por empresa (registro de resultados) */
    private function ingresos(User $u, int $anio, ?int $empresaId): array
    {
        return Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)
            ->where('periodo', 'like', $anio.'-%')->where('clasificacion', 'Ingreso')
            ->when($empresaId, fn ($q) => $q->where('empresa_id', $empresaId))
            ->selectRaw('empresa_id, SUM(importe_sin_igv) as total')->groupBy('empresa_id')
            ->pluck('total', 'empresa_id')->map(fn ($v) => (float) $v)->all();
    }

    /**
     * Gastos del año sin sustento: si no se sustentan podrían no ser deducibles. El impacto lo determina el Contador.
     *
     * @return array{registros: int, importe: float}
     */
    private function gastosSinSustento(User $u, int $anio, ?int $empresaId): array
    {
        $q = Alcance::aplicar(ContabResultado::query(), 'contab-resultados', $u)
            ->where('periodo', 'like', $anio.'-%')->whereNotIn('clasificacion', ['Ingreso', 'Otros ingresos', 'Impuesto a la renta'])
            ->where(fn ($w) => $w->whereNull('sustento')->orWhere('sustento', ''))->whereNull('sustento_archivo')
            ->when($empresaId, fn ($x) => $x->where('empresa_id', $empresaId));

        return ['registros' => (clone $q)->count(), 'importe' => round((float) (clone $q)->sum('importe_sin_igv'), 2)];
    }
}

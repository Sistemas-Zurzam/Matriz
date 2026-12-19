<?php

namespace App\Contabilidad;

use App\Models\Auditoria;
use App\Models\CierreContable;
use App\Models\ContabBalance;
use App\Models\ContabResultado;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cierre contable de un mes por empresa. Al cerrar, los registros de resultados y de balance del mes pasan a Cerrado
 * (no se editan ni se agregan otros). Reabrir exige motivo y queda en la bitácora.
 */
final class CierreMensual
{
    public const RECURSOS = ['contab-resultados', 'contab-balances'];

    /** El mes (YYYY-MM) al que pertenece un registro contable, o null si el recurso no se cierra por mes. */
    public static function periodoDe(string $recurso, array $datos): ?string
    {
        $p = match ($recurso) {
            'contab-resultados' => $datos['periodo'] ?? null,
            'contab-balances' => isset($datos['fecha_corte']) ? substr((string) $datos['fecha_corte'], 0, 7) : null,
            default => null,
        };

        return $p ?: null;
    }

    public static function estaCerrado(int $empresaId, string $periodo): bool
    {
        return CierreContable::where('empresa_id', $empresaId)->where('periodo', $periodo)->where('cerrado', true)->exists();
    }

    /**
     * Condiciones para cerrar y su resultado.
     *
     * @return list<array{texto: string, cumple: bool}>
     */
    public function condiciones(int $empresaId, string $periodo): array
    {
        $res = ContabResultado::where('empresa_id', $empresaId)->where('periodo', $periodo)->toBase()->selectRaw("count(*) as n, sum(case when estado in ('Validado','Cerrado') then 1 else 0 end) as ok")->first();
        [$ini, $fin] = $this->rango($periodo);
        $bal = ContabBalance::where('empresa_id', $empresaId)->whereBetween('fecha_corte', [$ini, $fin])->toBase()
            ->selectRaw("count(*) as n, sum(case when estado in ('Validado','Cerrado') then 1 else 0 end) as ok, sum(case when grupo_contable = 'Activo' then importe_saldo else 0 end) as activo, sum(case when grupo_contable = 'Pasivo' then importe_saldo else 0 end) as pasivo, sum(case when grupo_contable = 'Patrimonio' then importe_saldo else 0 end) as patrimonio")->first();
        $cuadre = round((float) $bal->activo - (float) $bal->pasivo - (float) $bal->patrimonio, 2);

        return [
            ['texto' => 'Hay registro de resultados del mes', 'cumple' => $res->n > 0],
            ['texto' => 'Todos los resultados están validados', 'cumple' => $res->n > 0 && $res->ok == $res->n],
            ['texto' => 'Hay registro de balance dentro del mes', 'cumple' => $bal->n > 0],
            ['texto' => 'Todo el balance está validado', 'cumple' => $bal->n > 0 && $bal->ok == $bal->n],
            ['texto' => 'El balance cuadra (activo − pasivo − patrimonio = 0)', 'cumple' => $bal->n > 0 && abs($cuadre) <= 0.5],
        ];
    }

    public function cerrar(int $empresaId, string $periodo, User $u): CierreContable
    {
        return DB::transaction(function () use ($empresaId, $periodo, $u) {
            $c = CierreContable::firstOrNew(['empresa_id' => $empresaId, 'periodo' => $periodo]);
            [$ini, $fin] = $this->rango($periodo);
            $this->marcar($empresaId, $periodo, $ini, $fin, 'Validado', 'Cerrado');
            $c->forceFill(['cerrado' => true, 'cerrado_por' => $u->id, 'cerrado_en' => now()])->save();
            Auditoria::registrar('cierre_contable', 'cierres-contables', $c->id, ['empresa_id' => $empresaId, 'periodo' => $periodo]);

            return $c;
        });
    }

    public function reabrir(CierreContable $c, string $motivo, User $u): CierreContable
    {
        return DB::transaction(function () use ($c, $motivo, $u) {
            [$ini, $fin] = $this->rango($c->periodo);
            $this->marcar($c->empresa_id, $c->periodo, $ini, $fin, 'Cerrado', 'Validado');
            $c->forceFill(['cerrado' => false, 'reabierto_por' => $u->id, 'reabierto_en' => now(), 'motivo_reapertura' => $motivo, 'reaperturas' => $c->reaperturas + 1])->save();
            Auditoria::registrar('reapertura_contable', 'cierres-contables', $c->id, ['empresa_id' => $c->empresa_id, 'periodo' => $c->periodo, 'motivo' => $motivo]);

            return $c;
        });
    }

    private function marcar(int $empresaId, string $periodo, string $ini, string $fin, string $de, string $a): void
    {
        ContabResultado::where('empresa_id', $empresaId)->where('periodo', $periodo)->where('estado', $de)->update(['estado' => $a]);
        ContabBalance::where('empresa_id', $empresaId)->whereBetween('fecha_corte', [$ini, $fin])->where('estado', $de)->update(['estado' => $a]);
    }

    /** @return array{0: string, 1: string} */
    private function rango(string $periodo): array
    {
        $d = Carbon::createFromFormat('Y-m-d', $periodo.'-01');

        return [$d->toDateString(), $d->copy()->endOfMonth()->toDateString()];
    }
}

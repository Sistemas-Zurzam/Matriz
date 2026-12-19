<?php

namespace App\Contabilidad;

use App\Models\Banco;
use App\Models\CobroPago;
use App\Models\ContabBalance;
use App\Models\Deuda;
use App\Models\Empresa;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;

/**
 * Cruce del balance contable con lo que registra Tesorería, por empresa y fecha de corte.
 * Cada cruce se muestra solo a quien puede ver ambos registros: Contabilidad no recibe datos internos de Tesorería.
 * No guarda nada y no corrige nada: indica dónde las dos áreas no dicen lo mismo.
 */
final class CrucesTesoreria
{
    public const TOLERANCIA = 1.0;

    /** @return array<string, array{nombre: string, recurso: string}> */
    public const CRUCES = [
        'efectivo' => ['nombre' => 'Efectivo y equivalentes vs. saldo en libros de Bancos y caja', 'recurso' => 'bancos'],
        'cxc_terceros' => ['nombre' => 'Cuentas por cobrar a terceros vs. Por cobrar y pagar', 'recurso' => 'cobros-pagos'],
        'cxc_vinculadas' => ['nombre' => 'Cuentas por cobrar a vinculadas vs. Por cobrar y pagar', 'recurso' => 'cobros-pagos'],
        'cxp_terceros' => ['nombre' => 'Cuentas por pagar a terceros vs. Por cobrar y pagar', 'recurso' => 'cobros-pagos'],
        'cxp_vinculadas' => ['nombre' => 'Cuentas por pagar a vinculadas vs. Por cobrar y pagar', 'recurso' => 'cobros-pagos'],
        'deuda' => ['nombre' => 'Obligaciones financieras vs. Préstamos', 'recurso' => 'deudas'],
    ];

    /** @return array<string, mixed> */
    public function generar(User $u, ?string $fecha = null, ?int $empresa = null): array
    {
        abort_unless(Permisos::puede($u, 'contab-balances', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $cortes = Alcance::aplicar(ContabBalance::query(), 'contab-balances', $u)->toBase()->distinct()->orderByDesc('fecha_corte')->limit(36)->pluck('fecha_corte')->map(fn ($f) => substr((string) $f, 0, 10))->all();
        $fecha ??= $cortes[0] ?? null;
        $visibles = array_keys(array_filter(self::CRUCES, fn ($c) => Permisos::puede($u, $c['recurso'], 'ver')));
        $r = ['fecha' => $fecha, 'cortes' => $cortes, 'empresas' => [], 'sin_acceso' => ! $visibles];
        if ($fecha === null || ! $visibles) {
            return $r;
        }
        $empresas = Alcance::aplicar(Empresa::query(), 'empresas', $u)->when($empresa, fn ($q) => $q->where('id', $empresa))->orderBy('razon_social')->get(['id', 'razon_social', 'nombre_comercial']);
        foreach ($empresas as $e) {
            $filas = [];
            foreach ($visibles as $clave) {
                $filas[] = ['clave' => $clave, 'nombre' => self::CRUCES[$clave]['nombre']] + $this->cruce($u, $clave, $e->id, $fecha);
            }
            $r['empresas'][] = ['id' => $e->id, 'nombre' => $e->nombre_comercial ?: $e->razon_social, 'cruces' => $filas];
        }

        return $r;
    }

    /** @return array{contable: ?float, tesoreria: ?float, diferencia: ?float, estado: string, nota: ?string} */
    public function cruce(User $u, string $clave, int $empresaId, string $fecha): array
    {
        $bal = fn (string $grupo, array $prefijos, ?bool $vinc) => ContabBalance::where('empresa_id', $empresaId)->whereDate('fecha_corte', $fecha)->where('grupo_contable', $grupo)
            ->where(fn ($q) => collect($prefijos)->each(fn ($p) => $q->orWhere('cuenta_contable', 'like', $p.'%')))->when($vinc !== null, fn ($q) => $q->where('vinculada', $vinc));
        $nota = null;
        switch ($clave) {
            case 'efectivo':
                $c = $bal('Activo', ['10'], null);
                $b = Alcance::aplicar(Banco::query(), 'bancos', $u)->where('empresa_id', $empresaId)->whereDate('fecha_corte', '<=', $fecha)->orderByDesc('fecha_corte')->get();
                $corte = $b->isEmpty() ? null : substr((string) $b->first()->fecha_corte, 0, 10);
                $b = $b->filter(fn ($x) => substr((string) $x->fecha_corte, 0, 10) === $corte);
                $conv = $b->filter(fn ($x) => $x->saldo_libros !== null && ($x->moneda !== 'USD' || $x->tipo_cambio));
                $t = $b->isEmpty() ? null : $conv->sum(fn ($x) => (float) $x->saldo_libros * ($x->moneda === 'USD' ? (float) $x->tipo_cambio : 1));
                $b->isNotEmpty() && $conv->count() < $b->count() && $nota = ($b->count() - $conv->count()).' cuenta(s) sin saldo en libros o sin tipo de cambio no se suman.';
                $corte && $corte !== $fecha && $nota = trim(($nota ?? '').' Último corte de Bancos y caja: '.date('d/m/Y', strtotime($corte)).'.');
                break;
            case 'deuda':
                $c = $bal('Pasivo', ['45'], null);
                $d = Alcance::aplicar(Deuda::query(), 'deudas', $u)->where('empresa_id', $empresaId)->where(fn ($q) => $q->whereNull('estado_deuda')->orWhere('estado_deuda', '!=', 'Cancelado'))->where(fn ($q) => $q->whereNull('moneda')->orWhere('moneda', '!=', 'USD'))->get();
                $t = $d->isEmpty() ? null : $d->sum(fn ($x) => (float) $x->capital_pendiente);
                $nota = 'Solo préstamos en soles.';
                break;
            default:
                [$tipo, $vinc] = ['cxc_terceros' => ['Cobrar', false], 'cxc_vinculadas' => ['Cobrar', true], 'cxp_terceros' => ['Pagar', false], 'cxp_vinculadas' => ['Pagar', true]][$clave];
                $c = $tipo === 'Cobrar' ? $bal('Activo', ['12', '13'], $vinc) : $bal('Pasivo', ['42', '43'], $vinc);
                $d = Alcance::aplicar(CobroPago::query(), 'cobros-pagos', $u)->where('empresa_id', $empresaId)->where('tipo', $tipo)->where('vinculada', $vinc)->where(fn ($q) => $q->whereNull('fecha_corte')->orWhereDate('fecha_corte', '<=', $fecha))->get();
                $t = $d->isEmpty() ? null : $d->sum(fn ($x) => (float) $x->saldo);
        }
        $contable = $c->exists() ? round((float) $c->sum('importe_saldo'), 2) : null;
        $tes = $t === null ? null : round($t, 2);
        if ($contable === null || $tes === null) {
            return ['contable' => $contable, 'tesoreria' => $tes, 'diferencia' => null, 'estado' => $contable === null && $tes === null ? 'Sin datos' : ($contable === null ? 'Falta dato contable' : 'Falta dato de Tesorería'), 'nota' => $nota];
        }
        $dif = round($contable - $tes, 2);

        return ['contable' => $contable, 'tesoreria' => $tes, 'diferencia' => $dif, 'estado' => abs($dif) <= self::TOLERANCIA ? 'Coincide' : 'Difiere', 'nota' => $nota];
    }
}

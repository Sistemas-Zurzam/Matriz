<?php

namespace App\Contabilidad;

use App\Models\ContabBalance;
use App\Models\Empresa;
use App\Models\User;
use App\Registros\Alcance;

/**
 * Situación financiera a una fecha de corte: activo, pasivo y patrimonio por empresa, su cuadre (A − P − Pt) y el endeudamiento.
 * La fila del grupo quita las cuentas por cobrar y por pagar entre vinculadas. Sale del registro de balance; no guarda nada.
 */
final class SituacionFinanciera
{
    /**
     * @return array<string, mixed>
     */
    public function generar(User $u, ?string $fecha = null, ?int $empresa = null): array
    {
        $cortes = Alcance::aplicar(ContabBalance::query(), 'contab-balances', $u)->toBase()->distinct()->orderByDesc('fecha_corte')->limit(36)->pluck('fecha_corte')
            ->map(fn ($f) => substr((string) $f, 0, 10))->all();
        $fecha ??= $cortes[0] ?? null;
        $empresas = Alcance::aplicar(Empresa::query(), 'empresas', $u)->when($empresa, fn ($q) => $q->where('id', $empresa))->orderBy('razon_social')->get(['id', 'razon_social', 'nombre_comercial']);
        $respuesta = ['fecha' => $fecha, 'cortes' => $cortes, 'columnas' => [], 'eliminaciones' => null, 'grupo' => null, 'avisos' => []];
        if ($fecha === null) {
            return $respuesta;
        }
        $sumas = $this->sumas($u, $fecha, $empresas->pluck('id')->all());

        $tot = ['activo' => 0.0, 'pasivo' => 0.0, 'patrimonio' => 0.0];
        $elim = ['activo' => 0.0, 'pasivo' => 0.0];
        $estados = [];
        foreach ($empresas as $e) {
            $d = $sumas[$e->id] ?? null;
            $v = ['activo' => $d['Activo']['total'] ?? 0.0, 'pasivo' => $d['Pasivo']['total'] ?? 0.0, 'patrimonio' => $d['Patrimonio']['total'] ?? 0.0];
            foreach ($tot as $k => $_) {
                $tot[$k] += $v[$k];
            }
            $elim['activo'] -= $d['Activo']['vinculada'] ?? 0.0;
            $elim['pasivo'] -= $d['Pasivo']['vinculada'] ?? 0.0;
            $estado = $this->estado($d['_n'] ?? 0, $d['_validados'] ?? 0, $d['_cerrados'] ?? 0);
            $estados[] = $estado;
            $cuadre = $v['activo'] - $v['pasivo'] - $v['patrimonio'];
            $respuesta['columnas'][] = ['id' => $e->id, 'nombre' => $e->nombre_comercial ?: $e->razon_social, 'estado' => $estado] + $this->fila($v, $cuadre);
            if ($estado !== 'Sin datos' && abs($cuadre) > 0.5) {
                $respuesta['avisos'][] = ($e->nombre_comercial ?: $e->razon_social).' no cuadra: activo − pasivo − patrimonio da S/ '.number_format($cuadre, 2).'. Revise que estén todas las cuentas del balance.';
            }
        }
        if ($empresa !== null) {
            return $respuesta;
        }
        $g = ['activo' => $tot['activo'] + $elim['activo'], 'pasivo' => $tot['pasivo'] + $elim['pasivo'], 'patrimonio' => $tot['patrimonio']];
        $conDatos = array_values(array_filter($estados, fn ($x) => $x !== 'Sin datos'));
        $estadoGrupo = ! $conDatos ? 'Sin datos' : (in_array('Preliminar', $conDatos, true) ? 'Preliminar' : (count(array_unique($conDatos)) === 1 && $conDatos[0] === 'Cerrado' ? 'Cerrado' : 'Revisado'));
        $cuadreGrupo = $g['activo'] - $g['pasivo'] - $g['patrimonio'];
        $respuesta['eliminaciones'] = ['activo' => round($elim['activo'], 2), 'pasivo' => round($elim['pasivo'], 2)];
        $respuesta['grupo'] = ['estado' => $estadoGrupo] + $this->fila($g, $cuadreGrupo);
        if (abs($elim['activo'] - $elim['pasivo']) > 0.5) {
            $respuesta['avisos'][] = 'Los saldos entre vinculadas no cuadran: las cuentas por cobrar entre empresas del grupo ('.number_format(abs($elim['activo']), 2).') difieren de las por pagar ('.number_format(abs($elim['pasivo']), 2).'). Falta conciliar los saldos internos.';
        }

        return $respuesta;
    }

    /** @return array<int, array<string, mixed>> */
    private function sumas(User $u, string $fecha, array $empresaIds): array
    {
        $filas = Alcance::aplicar(ContabBalance::query(), 'contab-balances', $u)->where('fecha_corte', $fecha)->whereIn('empresa_id', $empresaIds)
            ->toBase()->selectRaw("empresa_id, grupo_contable, vinculada, sum(importe_saldo) as total, count(*) as n, sum(case when estado in ('Validado','Cerrado') then 1 else 0 end) as validados, sum(case when estado = 'Cerrado' then 1 else 0 end) as cerrados")
            ->groupBy('empresa_id', 'grupo_contable', 'vinculada')->get();
        $salida = [];
        foreach ($filas as $f) {
            $d = &$salida[$f->empresa_id];
            $d ??= ['_n' => 0, '_validados' => 0, '_cerrados' => 0];
            $d[$f->grupo_contable] ??= ['total' => 0.0, 'vinculada' => 0.0];
            $d[$f->grupo_contable]['total'] += (float) $f->total;
            $f->vinculada && $d[$f->grupo_contable]['vinculada'] += (float) $f->total;
            $d['_n'] += (int) $f->n;
            $d['_validados'] += (int) $f->validados;
            $d['_cerrados'] += (int) $f->cerrados;
            unset($d);
        }

        return $salida;
    }

    private function estado(int $n, int $validados, int $cerrados): string
    {
        return match (true) {
            $n === 0 => 'Sin datos',
            $cerrados === $n => 'Cerrado',
            $validados === $n => 'Revisado',
            default => 'Preliminar',
        };
    }

    /**
     * @param  array{activo: float, pasivo: float, patrimonio: float}  $v
     * @return array{activo: float, pasivo: float, patrimonio: float, cuadre: float, endeudamiento: float|null}
     */
    private function fila(array $v, float $cuadre): array
    {
        return ['activo' => round($v['activo'], 2), 'pasivo' => round($v['pasivo'], 2), 'patrimonio' => round($v['patrimonio'], 2), 'cuadre' => round($cuadre, 2),
            'endeudamiento' => $v['activo'] > 0 ? round($v['pasivo'] / $v['activo'] * 100, 1) : null];
    }
}

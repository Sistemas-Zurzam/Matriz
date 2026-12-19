<?php

namespace App\Ntv;

use App\Alertas\Alertas;
use App\Models\Alerta;
use App\Models\Cuenta;
use App\Models\MovimientoBancario;
use App\Models\NtvLinea;

/**
 * Cruza, por NTV, el reporte comercial, el logístico, las liquidaciones de pasarela, los comprobantes y el banco.
 * Una NTV solo queda «Conciliada» si no tiene ninguna diferencia. Lo que falta cargar no se asume: la regla que lo necesita no se evalúa.
 */
final class ConciliadorNtv
{
    private const TOL = 0.05;

    /** código => [descripción, área responsable, prioridad] */
    public const TIPOS = [
        'SC' => ['Cobro sin cuenta receptora', 'Tesorería', 'Alta'],
        'NI' => ['Separación en banco pendiente de identificar', 'Comercial', 'Media'],
        'IB' => ['Ingreso bancario sin NTV', 'Comercial', 'Media'],
        'DUP' => ['Pago duplicado en más de una NTV', 'Comercial', 'Alta'],
        'EFE' => ['Efectivo no depositado completo', 'Logística', 'Alta'],
        'CXC' => ['Entregado sin cobro del saldo', 'Logística', 'Alta'],
        'IMP' => ['Importe cobrado distinto al de la NTV', 'Logística', 'Media'],
        'EST' => ['Estado inconsistente entre reportes', 'Comercial', 'Media'],
        'SRZ' => ['Venta sin reporte logístico', 'Logística', 'Media'],
        'DEV' => ['Retornado o anulado con dinero cobrado sin devolver', 'Tesorería', 'Alta'],
        'CPB' => ['Entregado sin comprobante', 'Contador junior', 'Media'],
        'CPI' => ['Comprobante por importe distinto', 'Contador junior', 'Media'],
        'NC' => ['Retornado con comprobante sin nota de crédito', 'Contador junior', 'Media'],
        'PAS' => ['Pago por pasarela sin abono en banco', 'Tesorería', 'Alta'],
        'LOG' => ['Costo logístico no registrado', 'Logística', 'Baja'],
        'CMP' => ['Compensación pendiente por extravío', 'Logística', 'Media'],
        'FON' => ['Fondos recaudados por otra empresa sin liquidar', 'Tesorería', 'Alta'],
    ];

    private static function n(?string $t): string
    {
        return mb_strtolower(trim(strtr((string) $t, ['Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u'])));
    }

    /** Un n.º de operación se compara sin ceros a la izquierda ni símbolos. */
    private static function op(?string $t): string
    {
        return ltrim(preg_replace('/[^a-z0-9]/', '', mb_strtolower((string) $t)), '0');
    }

    private static function efectivo(?string $medio): bool
    {
        return str_contains(self::n($medio), 'efectivo');
    }

    /** @return array{ntvs: array<string, array>, banco_cargado: bool, fuentes: array<string,int>, ingresos_sin_ntv: array} */
    public function evaluar(): array
    {
        $lineas = NtvLinea::query()->get()->groupBy('ntv');
        $fuentes = NtvLinea::selectRaw('fuente, count(*) c')->groupBy('fuente')->pluck('c', 'fuente')->map(fn ($c) => (int) $c)->all();
        $banco = MovimientoBancario::where('importe', '>', 0)->get(['id', 'cuenta_id', 'fecha', 'nro_documento', 'concepto', 'importe', 'categoria']);
        $bancoCargado = $banco->isNotEmpty();
        $ops = $banco->mapWithKeys(fn ($m) => [self::op($m->nro_documento) => true])->forget('')->all();
        $conceptos = $banco->map(fn ($m) => self::n($m->concepto))->all();
        $cuentas = Cuenta::get();

        // operaciones que aparecen en más de una NTV
        $porOp = [];
        foreach ($lineas as $ntv => $ls) {
            foreach ($ls as $l) {
                if (($k = self::op($l->operacion)) !== '') {
                    $porOp[$k][$ntv] = true;
                }
            }
        }
        $duplicadas = array_filter($porOp, fn ($x) => count($x) > 1);

        $enBanco = function (?string $op) use ($ops, $conceptos): bool {
            $k = self::op($op);
            if ($k === '') {
                return false;
            }
            if (isset($ops[$k])) {
                return true;
            }
            foreach ($conceptos as $c) {
                if (strlen($k) >= 5 && str_contains($c, mb_strtolower($k))) {
                    return true;
                }
            }

            return false;
        };
        $cuentaDe = function (?string $texto) use ($cuentas) {
            $t = self::n($texto);
            if ($t === '') {
                return null;
            }

            return $cuentas->first(fn ($c) => self::n($c->nombre) === $t || ($c->ultimos4 && str_contains($t, $c->ultimos4)));
        };

        $salida = [];
        foreach ($lineas as $ntv => $ls) {
            $v = $ls->firstWhere('fuente', 'ntv');
            if (! $v) {
                continue;     // sin reporte comercial no hay venta que conciliar
            }
            $E = $ls->where('fuente', 'entregas');
            $P = $ls->where('fuente', 'pasarela');
            $C = $ls->where('fuente', 'comprob');
            $total = (float) $v->importe;
            $sep = (float) $v->importe_sep;
            $cobEnt = (float) $E->sum('importe');
            $cobros = round($sep + $cobEnt, 2);
            $anulada = str_contains(self::n($v->estado_fuente), 'anul');
            $est = self::n($E->last()?->estado_fuente);
            $log = match (true) {
                $E->isEmpty() => null, str_contains($est, 'entreg') => 'entregado', str_contains($est, 'retorn') || str_contains($est, 'devuel') => 'retornado',
                str_contains($est, 'anul') => 'anulado', str_contains($est, 'extrav') || str_contains($est, 'sinies') || str_contains($est, 'perd') => 'extraviado', default => 'otro',
            };
            $noRetorno = in_array($log, ['retornado', 'anulado'], true) || $anulada;
            $devuelto = (float) $E->sum('importe_aux');
            $compr = $C->filter(fn ($c) => ! str_contains(self::n($c->tipo), 'credito') && ! str_contains(self::n($c->tipo), 'nota'));
            $notas = $C->filter(fn ($c) => str_contains(self::n($c->tipo), 'credito') || str_contains(self::n($c->tipo), 'nota'));

            $h = [];     // hallazgos: código => [mensaje, importe]
            $cobrosLin = collect();
            $sep > 0 && $cobrosLin->push((object) ['medio' => $v->medio, 'cuenta' => $v->cuenta, 'op' => $v->operacion, 'importe' => $sep, 'sep' => true]);
            foreach ($E->where('importe', '>', 0) as $e) {
                $cobrosLin->push((object) ['medio' => $e->medio, 'cuenta' => $e->cuenta, 'op' => $e->operacion, 'importe' => (float) $e->importe, 'sep' => false]);
            }
            $sinCuenta = $cobrosLin->first(fn ($c) => ! self::efectivo($c->medio) && trim((string) $c->cuenta) === '');
            $sinCuenta && $h['SC'] = ['Cobro de S/ '.number_format($sinCuenta->importe, 2).' sin cuenta receptora', $sinCuenta->importe];
            if ($bancoCargado) {
                $ni = $cobrosLin->first(fn ($c) => $c->sep && ! self::efectivo($c->medio) && ! $enBanco($c->op));
                $ni && $h['NI'] = ['La separación de S/ '.number_format($ni->importe, 2).' no se encuentra en el banco', $ni->importe];
            }
            foreach ($cobrosLin as $c) {
                if (($k = self::op($c->op)) !== '' && isset($duplicadas[$k])) {
                    $h['DUP'] = ["La operación {$c->op} figura en otras NTV: ".implode(', ', array_diff(array_keys($duplicadas[$k]), [$ntv])), $c->importe];
                }
            }
            $ef = $cobrosLin->first(fn ($c) => self::efectivo($c->medio) && (self::op($c->op) === '' || ($bancoCargado && ! $enBanco($c->op))));
            $ef && $h['EFE'] = ['Efectivo de S/ '.number_format($ef->importe, 2).' sin depósito identificado', $ef->importe];
            if (! $anulada && $log === 'entregado' && $cobros < $total - self::TOL) {
                $h['CXC'] = ['Entregado con saldo sin cobrar: S/ '.number_format($total - $cobros, 2), round($total - $cobros, 2)];
            }
            if (! $anulada && $cobros > $total + self::TOL) {
                $h['IMP'] = ['Cobrado S/ '.number_format($cobros, 2).' contra una NTV de S/ '.number_format($total, 2), round($cobros - $total, 2)];
            }
            if (($anulada && $log === 'entregado') || (! $anulada && $log === 'anulado')) {
                $h['EST'] = ['La NTV figura '.($anulada ? 'anulada' : 'vigente').' y la entrega «'.($E->last()->estado_fuente).'»', null];
            }
            if (! $anulada && $E->isEmpty() && ($fuentes['entregas'] ?? 0) > 0) {
                $h['SRZ'] = ['La venta no aparece en el reporte logístico', $total];
            }
            if ($noRetorno && $cobros > self::TOL && $devuelto < $cobros - self::TOL) {
                $h['DEV'] = ['Cobrado S/ '.number_format($cobros, 2).', devuelto S/ '.number_format($devuelto, 2), round($cobros - $devuelto, 2)];
            }
            if (($fuentes['comprob'] ?? 0) > 0) {
                if (! $anulada && $log === 'entregado' && $compr->isEmpty()) {
                    $h['CPB'] = ['Entregado y sin comprobante emitido', $total];
                }
                if ($compr->isNotEmpty() && ! $noRetorno && abs((float) $compr->sum('importe') - $total) > self::TOL) {
                    $h['CPI'] = ['Comprobante por S/ '.number_format((float) $compr->sum('importe'), 2).' contra NTV de S/ '.number_format($total, 2), round(abs((float) $compr->sum('importe') - $total), 2)];
                }
                if ($noRetorno && $compr->isNotEmpty() && $notas->isEmpty()) {
                    $h['NC'] = ['Retornado o anulado con comprobante y sin nota de crédito', (float) $compr->sum('importe')];
                }
            }
            if ($bancoCargado) {
                foreach ($P as $p) {
                    $neto = (float) $p->importe_aux ?: (float) $p->importe - (float) $p->importe_sep;
                    $ok = $enBanco($p->documento) || $banco->contains(fn ($m) => abs((float) $m->importe - $neto) <= self::TOL
                        && (! $p->fecha_aux || ($m->fecha >= $p->fecha_aux->copy()->subDays(3) && $m->fecha <= $p->fecha_aux->copy()->addDays(7))));
                    if (! $ok) {
                        $h['PAS'] = ['La liquidación de S/ '.number_format($neto, 2).' no tiene abono en el banco', $neto];
                    }
                }
            }
            if ($log === 'entregado' && ($fuentes['entregas'] ?? 0) > 0 && (float) $E->sum('importe_sep') <= 0) {
                $h['LOG'] = ['La entrega no tiene costo de distribución registrado', null];
            }
            if ($log === 'extraviado' && (float) $E->sum('compensacion') <= 0) {
                $h['CMP'] = ['Extraviado sin compensación registrada', $total];
            }
            foreach ($cobrosLin->merge($P->map(fn ($p) => (object) ['cuenta' => $p->cuenta, 'importe' => (float) $p->importe, 'medio' => 'pasarela'])) as $c) {
                $cu = $cuentaDe($c->cuenta);
                if ($cu && $v->empresa_id && $cu->empresa_id !== $v->empresa_id) {
                    $h['FON'] = ['Cobro de S/ '.number_format($c->importe, 2).' recibido en una cuenta de otra empresa del grupo', $c->importe];
                    break;
                }
            }

            $salida[$ntv] = [
                'ntv' => $ntv, 'empresa_id' => $v->empresa_id, 'fecha' => $v->fecha?->toDateString(), 'total' => $total, 'cobros' => $cobros, 'saldo' => round($total - $cobros, 2),
                'anulada' => $anulada, 'entregado' => $log === 'entregado', 'costo_logistico' => round((float) $E->sum('importe_sep'), 2), 'devuelto' => round($devuelto, 2),
                'estado_venta' => $v->estado_fuente, 'estado_logistico' => $E->last()?->estado_fuente, 'comprobantes' => round((float) $compr->sum('importe'), 2),
                'estado' => $h ? 'Con diferencias' : ($anulada ? 'Anulada' : 'Conciliada'),
                'hallazgos' => collect($h)->map(fn ($x, $k) => ['tipo' => $k, 'descripcion' => self::TIPOS[$k][0], 'area' => self::TIPOS[$k][1], 'mensaje' => $x[0], 'importe' => $x[1]])->values()->all(),
            ];
        }

        // ingresos del banco que no se explican con ninguna NTV (solo si hay operaciones cargadas)
        $sinNtv = [];
        if ($bancoCargado && $lineas->isNotEmpty()) {
            $conocidas = [];
            foreach ($lineas as $ls) {
                foreach ($ls as $l) {
                    foreach ([$l->operacion, $l->documento] as $x) {
                        ($k = self::op($x)) !== '' && $conocidas[$k] = true;
                    }
                }
            }
            $codigos = $lineas->keys()->map(fn ($k) => mb_strtolower((string) $k))->all();
            $desde = NtvLinea::where('fuente', 'ntv')->min('fecha');
            foreach ($banco as $m) {
                if (self::n($m->categoria) === 'transferencias internas' || ($desde && $m->fecha->toDateString() < substr((string) $desde, 0, 10))) {
                    continue;
                }
                $k = self::op($m->nro_documento);
                if (($k !== '' && isset($conocidas[$k])) || collect($codigos)->contains(fn ($c) => strlen($c) >= 3 && str_contains(self::n($m->concepto), $c))) {
                    continue;
                }
                $sinNtv[] = ['id' => $m->id, 'fecha' => $m->fecha->toDateString(), 'concepto' => $m->concepto, 'importe' => (float) $m->importe, 'cuenta_id' => $m->cuenta_id];
            }
        }

        return ['ntvs' => $salida, 'banco_cargado' => $bancoCargado, 'fuentes' => $fuentes, 'ingresos_sin_ntv' => $sinNtv];
    }

    /** Abre (sin duplicar) las alertas de las diferencias y deja «Con evidencia» las que el cruce ya no detecta; las cierra Gerencia. */
    public function sincronizarAlertas(array $r, int $usuarioId): array
    {
        $vigentes = [];
        $abiertas = 0;
        foreach ($r['ntvs'] as $ntv => $x) {
            foreach ($x['hallazgos'] as $h) {
                $vigentes[$h['tipo'].'|'.$ntv] = true;
                $antes = Alerta::where('tipo', $h['tipo'])->where('clave', $ntv)->where('estado', '!=', 'Cerrada')->exists();
                Alertas::abrir($h['tipo'], $ntv, [
                    'empresa_id' => $x['empresa_id'], 'titulo' => "NTV {$ntv}: {$h['descripcion']}", 'descripcion' => $h['mensaje'], 'ntv' => $ntv,
                    'importe' => $h['importe'], 'prioridad' => self::TIPOS[$h['tipo']][2], 'area' => $h['area'], 'creado_por' => $usuarioId,
                    'origen_recurso' => 'ntv-lineas',
                ]);
                $antes || $abiertas++;
            }
        }
        foreach ($r['ingresos_sin_ntv'] as $m) {
            $vigentes['IB|mov'.$m['id']] = true;
            $antes = Alerta::where('tipo', 'IB')->where('clave', 'mov'.$m['id'])->where('estado', '!=', 'Cerrada')->exists();
            Alertas::abrir('IB', 'mov'.$m['id'], [
                'titulo' => 'Ingreso bancario sin NTV: '.mb_substr($m['concepto'], 0, 80), 'descripcion' => "Movimiento del {$m['fecha']} por S/ ".number_format($m['importe'], 2).' que no se asocia a ninguna NTV.',
                'importe' => $m['importe'], 'prioridad' => 'Media', 'area' => 'Comercial', 'origen_recurso' => 'movimientos-bancarios', 'origen_id' => $m['id'], 'creado_por' => $usuarioId,
            ]);
            $antes || $abiertas++;
        }
        $resueltas = 0;
        foreach (Alerta::whereIn('tipo', array_keys(self::TIPOS))->where('estado', 'Abierta')->get() as $a) {
            $clave = $a->tipo.'|'.$a->clave;
            if (! isset($vigentes[$clave]) && $a->origen_recurso !== null) {
                $a->forceFill(['estado' => 'Con evidencia', 'referencia_evidencia' => 'La conciliación ya no detecta la diferencia'])->save();
                $resueltas++;
            }
        }

        return ['abiertas' => $abiertas, 'resueltas' => $resueltas, 'vigentes' => count($vigentes)];
    }
}

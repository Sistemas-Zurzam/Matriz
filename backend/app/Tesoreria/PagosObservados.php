<?php

namespace App\Tesoreria;

use App\Models\MovimientoBancario;
use App\Models\User;
use App\Registros\Alcance;
use Illuminate\Support\Facades\DB;

/**
 * Egresos del extracto que piden revisión: sin categoría, con categoría genérica o sin beneficiario.
 * Cada observación dice qué falta; no afirma que haya una irregularidad.
 */
final class PagosObservados
{
    public const QUE_FALTA = [
        'Sin categoría' => 'Definir la categoría del pago',
        'Categoría genérica' => 'Precisar el concepto del pago: la categoría es genérica',
        'Sin beneficiario' => 'Identificar al beneficiario del pago',
        'Sin sustento' => 'Adjuntar el comprobante, contrato o documento que sustente el pago',
    ];

    public function __construct(private readonly AjustesTesoreria $ajustes) {}

    public function listar(User $u, array $f): array
    {
        $a = $this->ajustes->todos();
        $genericas = array_map('mb_strtolower', $a['categorias_genericas']);
        $base = Alcance::aplicar(MovimientoBancario::query(), 'movimientos-bancarios', $u)
            ->where('importe', '<', 0)
            ->where(fn ($q) => $q->whereNull('categoria')->orWhere('categoria', '!=', 'Transferencias internas'))
            ->when($f['empresa_id'] ?? null, fn ($q, $v) => $q->where('empresa_id', $v))
            ->when($f['cuenta_id'] ?? null, fn ($q, $v) => $q->where('cuenta_id', $v))
            ->when($f['periodo'] ?? null, fn ($q, $v) => $q->where('fecha', 'like', $v.'-%'));
        $totalEgresos = round(abs((float) (clone $base)->toBase()->sum('importe')), 2);

        // Solo se leen los egresos que piden atención (sin categoría, genéricos, sin beneficiario o ya sustentados): el resto no se carga.
        $candidatos = (clone $base)->where(fn ($q) => $q->whereNull('categoria')->orWhere('categoria', '')->orWhereIn(DB::raw('lower(categoria)'), $genericas)
            ->orWhereNull('beneficiario')->orWhere('beneficiario', '')->orWhere('sustento_estado', '!=', 'Pendiente'))
            ->select(['id', 'fecha', 'empresa_id', 'cuenta_id', 'concepto', 'nro_documento', 'importe', 'categoria', 'beneficiario', 'sustento_estado', 'sustento', 'observacion_pago', 'sustento_archivo', 'sustento_nombre', 'sustentado_por', 'creado_por', 'estado'])
            ->orderBy('importe')->limit(5000)->toBase()->get();
        $cuentas = DB::table('cuentas')->pluck('nombre', 'id');
        $empresas = DB::table('empresas')->pluck('razon_social', 'id');

        $filas = [];
        foreach ($candidatos as $m) {
            $motivos = [];
            $m->categoria === null || trim($m->categoria) === '' ? $motivos[] = 'Sin categoría' : (in_array(mb_strtolower($m->categoria), $genericas, true) ? $motivos[] = 'Categoría genérica' : null);
            trim((string) $m->beneficiario) === '' && $motivos[] = 'Sin beneficiario';
            $cerrado = $m->sustento_estado !== 'Pendiente';
            if (! $motivos && ! $cerrado) {
                continue;
            }
            // Un pago observado sin archivo ni referencia de sustento también debe sustentarse.
            ! $cerrado && ! $m->sustento_archivo && trim((string) $m->sustento) === '' && $motivos[] = 'Sin sustento';
            $monto = abs((float) $m->importe);
            $filas[] = [
                'id' => $m->id, 'fecha' => substr((string) $m->fecha, 0, 10), 'empresa' => $empresas[$m->empresa_id] ?? null, 'cuenta' => $cuentas[$m->cuenta_id] ?? null, 'concepto' => $m->concepto,
                'nro_documento' => $m->nro_documento, 'importe' => round($monto, 2), 'categoria' => $m->categoria, 'beneficiario' => $m->beneficiario,
                'motivos' => $motivos, 'que_falta' => array_map(fn ($x) => self::QUE_FALTA[$x], $motivos),
                'prioridad' => $monto >= $a['umbral_alta'] ? 'Alta' : ($monto >= $a['umbral_media'] ? 'Media' : 'Baja'),
                'sustento_estado' => $m->sustento_estado, 'sustento' => $m->sustento, 'observacion_pago' => $m->observacion_pago, 'tiene_archivo' => (bool) $m->sustento_archivo,
                'sustento_nombre' => $m->sustento_nombre, 'sustentado_por' => $m->sustentado_por, 'creado_por' => $m->creado_por, 'validado_mes' => $m->estado === 'Validado',
            ];
        }
        $orden = ['Alta' => 0, 'Media' => 1, 'Baja' => 2];
        usort($filas, fn ($x, $y) => [$orden[$x['prioridad']], -$x['importe']] <=> [$orden[$y['prioridad']], -$y['importe']]);

        $pendientes = array_filter($filas, fn ($x) => $x['sustento_estado'] === 'Pendiente');
        $sust = array_filter($filas, fn ($x) => $x['sustento_estado'] !== 'Pendiente');
        $suma = fn (array $x) => round(array_sum(array_column($x, 'importe')), 2);
        $alta = array_filter($pendientes, fn ($x) => $x['prioridad'] === 'Alta');

        $filas = array_values(array_filter($filas, fn ($x) => (empty($f['estado']) || $x['sustento_estado'] === $f['estado']) && (empty($f['prioridad']) || $x['prioridad'] === $f['prioridad'])));

        return [
            'ajustes' => $a,
            'tarjetas' => [
                'pendiente' => ['monto' => $suma($pendientes), 'cantidad' => count($pendientes), 'porcentaje_egresos' => $totalEgresos > 0 ? round($suma($pendientes) / $totalEgresos * 100, 1) : null],
                'prioridad_alta' => ['monto' => $suma($alta), 'cantidad' => count($alta)],
                'sustentados' => ['monto' => $suma($sust), 'cantidad' => count($sust)],
                'total_egresos' => $totalEgresos,
            ],
            'puntos_a_revisar' => $this->puntos($pendientes, $a),
            'truncado' => $candidatos->count() >= 5000,
            'pagos' => $filas,
        ];
    }

    public const DOCUMENTOS = [
        'Factura o recibo por honorarios',
        'Contrato u orden de servicio',
        'Constancia de transferencia con nombre y cuenta del beneficiario',
        'Aprobación interna del pago',
    ];

    /**
     * Resume qué revisar de los pagos pendientes: montos relevantes, falta de beneficiario y conceptos repetidos.
     * Los repetidos son una señal para confirmar, no una conclusión.
     *
     * @param  array<int, array<string, mixed>>  $pendientes
     * @param  array<string, mixed>  $a
     * @return array<string, mixed>
     */
    private function puntos(array $pendientes, array $a): array
    {
        $relevantes = array_filter($pendientes, fn ($x) => $x['importe'] >= $a['umbral_media']);
        $grupos = [];
        foreach ($pendientes as $x) {
            $grupos[mb_strtolower(trim((string) $x['empresa']).'|'.trim((string) $x['concepto']).'|'.number_format($x['importe'], 2, '.', ''))][] = $x;
        }
        $repetidos = [];
        foreach ($grupos as $g) {
            if (count($g) > 1) {
                $fechas = array_map(fn ($x) => $x['fecha'], $g);
                sort($fechas);
                $total = round(array_sum(array_column($g, 'importe')), 2);
                $repetidos[] = [
                    'empresa' => $g[0]['empresa'], 'concepto' => $g[0]['concepto'], 'veces' => count($g), 'total' => $total, 'fechas' => $fechas,
                    'mensaje' => sprintf('"%s" se repite %d veces por S/ %s (%s): confirmar si son servicios distintos o un mismo pago en partes.', $g[0]['concepto'], count($g), number_format($total, 2), implode(', ', $fechas)),
                ];
            }
        }

        return [
            'mayores_a_umbral' => ['cantidad' => count($relevantes), 'monto' => round(array_sum(array_column($relevantes, 'importe')), 2), 'umbral' => $a['umbral_media']],
            'sin_beneficiario' => count(array_filter($pendientes, fn ($x) => trim((string) $x['beneficiario']) === '')),
            'repetidos' => $repetidos,
            'documentos_a_solicitar' => self::DOCUMENTOS,
        ];
    }
}

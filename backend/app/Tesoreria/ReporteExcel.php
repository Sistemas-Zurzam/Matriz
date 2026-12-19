<?php

namespace App\Tesoreria;

use App\Models\Auditoria;
use App\Models\User;
use App\Registros\Permisos;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reporte de Tesorería para Gerencia en un solo Excel. Cada hoja sale solo si el perfil puede exportar los datos que la alimentan. */
final class ReporteExcel
{
    public function __construct(
        private readonly ResumenTesoreria $resumen, private readonly AntiguedadCuentas $antiguedad,
        private readonly ConciliacionBancaria $conciliacion, private readonly PagosObservados $observados,
    ) {}

    public function descargar(User $u, ?int $empresa, string $fecha): StreamedResponse
    {
        $puede = fn (string $m) => Permisos::puede($u, $m, 'exportar');
        abort_unless(collect(['saldos-diarios', 'cobros-pagos', 'partidas-conciliacion', 'movimientos-bancarios'])->contains($puede), 403, 'Su perfil no tiene permiso para esta acción');
        $libro = new Spreadsheet();
        $libro->removeSheetByIndex(0);
        $hojas = [];

        if ($puede('saldos-diarios') && $puede('cobros-pagos') && $puede('deudas')) {
            $r = $this->resumen->calcular($u, $empresa, null, $fecha)['tarjetas'];
            $f = [['Liquidez (S/)', $r['liquidez']['total_soles'] ?? null], ['Liquidez en dólares (US$, aparte)', $r['liquidez']['total_dolares'] ?? null], ['Deuda financiera (S/)', $r['deuda']['monto'] ?? null],
                ['Costo financiero mensual (S/)', $r['costo_financiero']['monto'] ?? null], ['Por cobrar (S/)', $r['por_cobrar']['monto'] ?? null], ['Por pagar (S/)', $r['por_pagar']['monto'] ?? null], ['Capital de trabajo (S/)', $r['capital_trabajo']]];
            $hojas[] = ['Resumen', ['Indicador', 'Valor'], $f, $empresa ? 'Una empresa' : 'Todo el grupo (sin cuentas entre vinculadas)'];
        }
        if ($puede('cobros-pagos')) {
            $a = $this->antiguedad->calcular($u, $empresa, $fecha);
            foreach (['por_cobrar' => 'Antigüedad por cobrar', 'por_pagar' => 'Antigüedad por pagar'] as $k => $titulo) {
                $enc = array_merge(['Contraparte', 'Documentos'], array_values(AntiguedadCuentas::TRAMOS), ['Total']);
                $f = array_map(fn ($c) => array_merge([$c['contraparte'], $c['documentos']], array_map(fn ($t) => $c[$t], array_keys(AntiguedadCuentas::TRAMOS)), [$c['total']]), $a[$k]['contrapartes']);
                $f[] = array_merge(['TOTAL', $a[$k]['documentos']], array_map(fn ($t) => $a[$k]['totales'][$t], array_keys(AntiguedadCuentas::TRAMOS)), [$a[$k]['total']]);
                $hojas[] = [$titulo, $enc, $f, "A la fecha {$a['fecha']}"];
            }
        }
        if ($puede('partidas-conciliacion')) {
            $c = $this->conciliacion->calcular($u, $empresa, $fecha);
            $f = array_map(fn ($x) => [$x['empresa'], $x['cuenta'], $x['saldo_extracto'], $x['saldo_libros'], $x['diferencia'], $x['partidas_pendientes'], $x['sin_explicar'], $x['estado']], $c['cuentas']);
            $hojas[] = ['Conciliación', ['Empresa', 'Cuenta', 'Saldo extracto', 'Saldo libros', 'Diferencia', 'Partidas pendientes', 'Sin explicar', 'Estado'], $f, "A la fecha {$c['fecha']}"];
        }
        if ($puede('movimientos-bancarios')) {
            $o = $this->observados->listar($u, ['empresa_id' => $empresa]);
            $f = array_map(fn ($p) => [$p['fecha'], $p['empresa'], $p['cuenta'], $p['concepto'], $p['importe'], $p['prioridad'], implode(' · ', $p['que_falta']), $p['sustento_estado']], $o['pagos']);
            $hojas[] = ['Pagos observados', ['Fecha', 'Empresa', 'Cuenta', 'Concepto', 'Importe', 'Prioridad', 'Qué falta', 'Sustento'], $f, 'Indica qué falta sustentar; no afirma irregularidades'];
        }

        foreach ($hojas as [$titulo, $enc, $filas, $nota]) {
            $h = $libro->createSheet()->setTitle($titulo);
            $h->setCellValue('A1', "Tesorería · $titulo")->getStyle('A1')->getFont()->setBold(true)->setSize(13);
            $h->setCellValue('A2', $nota);
            foreach ($enc as $i => $t) {
                $h->setCellValue([$i + 1, 4], $t);
            }
            $h->getStyle([1, 4, count($enc), 4])->getFont()->setBold(true);
            foreach ($filas as $i => $fila) {
                foreach (array_values($fila) as $j => $v) {
                    $h->setCellValue([$j + 1, 5 + $i], $v);
                    is_float($v) || is_int($v) ? $h->getStyle([$j + 1, 5 + $i])->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1) : null;
                }
            }
            foreach (range(1, count($enc)) as $i) {
                $h->getColumnDimensionByColumn($i)->setAutoSize(true);
            }
        }
        Auditoria::registrar('exportar', 'tesoreria', null, ['reporte' => array_column($hojas, 0), 'fecha' => $fecha]);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), 'tesoreria-'.str_replace('-', '', $fecha).'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}

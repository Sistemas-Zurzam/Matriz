<?php

namespace App\Contabilidad;

use App\Models\Auditoria;
use App\Models\User;
use App\Registros\Permisos;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Excel de los estados financieros, con la misma información que se ve en pantalla (incluidos el estado de cada columna y los avisos).
 * Cada reporte exige el permiso de exportar del registro que lo alimenta y deja constancia en la bitácora.
 */
final class ReporteContableExcel
{
    private const MONTO = '#,##0.00;[Red]-#,##0.00';

    private const LINEAS = [
        'ingresos' => 'Ingresos', 'costos_directos' => '(−) Costos directos', 'utilidad_bruta' => 'Utilidad bruta', 'gastos_operativos' => '(−) Gastos operativos',
        'utilidad_operativa' => 'Utilidad operativa', 'gastos_financieros' => '(−) Gastos financieros', 'otros_ingresos' => '(+) Otros ingresos', 'otros_gastos' => '(−) Otros gastos',
        'impuesto_renta' => '(−) Impuesto a la renta', 'utilidad_neta' => 'Utilidad neta', 'margen_neto' => 'Margen neto (%)',
    ];

    private const FUERTES = ['utilidad_bruta', 'utilidad_operativa', 'utilidad_neta'];

    /** Recurso cuyo permiso «exportar» exige cada reporte. */
    public const REPORTES = ['estado-resultados' => 'contab-resultados', 'situacion-financiera' => 'contab-balances', 'flujo-efectivo' => 'flujos', 'cruces' => 'contab-balances'];

    public function __construct(
        private readonly EstadoResultados $resultados, private readonly SituacionFinanciera $situacion,
        private readonly FlujoEfectivo $flujo, private readonly CrucesTesoreria $cruces,
    ) {}

    /** @param array{periodo?: string, fecha?: string, anio?: int, empresa_id?: int, tipo_corte?: string} $p */
    public function descargar(User $u, string $reporte, array $p): StreamedResponse
    {
        abort_unless(Permisos::puede($u, self::REPORTES[$reporte], 'exportar'), 403, 'Su perfil no tiene permiso para esta acción');
        $empresa = isset($p['empresa_id']) ? (int) $p['empresa_id'] : null;
        $libro = new Spreadsheet;
        $h = $libro->getActiveSheet();
        [$titulo, $sub, $archivo] = match ($reporte) {
            'estado-resultados' => $this->estadoResultados($h, $u, $p['periodo'], $empresa, $p['tipo_corte'] ?? null),
            'situacion-financiera' => $this->situacionFinanciera($h, $u, $p['fecha'] ?? null, $empresa),
            'flujo-efectivo' => $this->flujoEfectivo($h, $u, (int) $p['anio'], $empresa),
            'cruces' => $this->crucesTesoreria($h, $u, $p['fecha'] ?? null, $empresa),
        };
        $h->setTitle(mb_substr($titulo, 0, 31));
        $h->setCellValue('A1', 'Grupo Zurzam · '.$titulo)->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $h->setCellValue('A2', $sub);
        $h->setCellValue('A3', 'Generado el '.now()->format('d/m/Y H:i').' por '.$u->name.'. Importes en soles, sin IGV recuperable. Información de uso interno.');
        $h->getStyle('A3')->getFont()->setItalic(true)->setSize(9);
        $h->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        $h->getPageSetup()->setFitToPage(true);
        Auditoria::registrar('exportar', 'contabilidad', null, ['reporte' => $reporte] + $p);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), $archivo.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function estadoResultados(Worksheet $h, User $u, string $periodo, ?int $empresa, ?string $corte): array
    {
        $d = $this->resultados->generar($u, $periodo, $empresa, $corte);
        $cols = array_map(fn ($c) => ['nombre' => $c['nombre'], 'estado' => $c['estado'], 'v' => $c['valores']], $d['columnas']);
        $d['eliminaciones'] && $cols[] = ['nombre' => 'Eliminaciones', 'estado' => null, 'v' => $d['eliminaciones']['valores']];
        $d['grupo'] && $cols[] = ['nombre' => 'Grupo (gerencial)', 'estado' => $d['grupo']['estado'], 'v' => $d['grupo']['valores']];
        $this->encabezado($h, 5, array_merge(['Concepto'], array_column($cols, 'nombre')));
        $h->setCellValue([1, 6], 'Estado de la información');
        foreach ($cols as $i => $c) {
            $h->setCellValue([$i + 2, 6], $c['estado'] ?? '');
        }
        $fila = 7;
        foreach (self::LINEAS as $k => $texto) {
            $h->setCellValue([1, $fila], $texto);
            foreach ($cols as $i => $c) {
                $v = $c['v'][$k] ?? null;
                $v !== null && $this->monto($h, $i + 2, $fila, (float) $v, $k === 'margen_neto' ? '0.0"%"' : self::MONTO);
            }
            in_array($k, self::FUERTES, true) && $h->getStyle([1, $fila, count($cols) + 1, $fila])->getFont()->setBold(true);
            $fila++;
        }
        $this->avisos($h, $fila + 1, $d['avisos']);
        $this->ancho($h, count($cols) + 1);

        return ['Estado de resultados', 'Periodo '.$periodo.($corte ? ' · '.$corte : ''), 'estado-resultados-'.$periodo];
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function situacionFinanciera(Worksheet $h, User $u, ?string $fecha, ?int $empresa): array
    {
        $d = $this->situacion->generar($u, $fecha, $empresa);
        $this->encabezado($h, 5, ['Empresa', 'Activo', 'Pasivo', 'Patrimonio', 'Cuadre (A − P − Pt)', 'Endeudamiento (%)', 'Estado']);
        $fila = 6;
        $linea = function (string $nombre, array $v, bool $fuerte = false) use ($h, &$fila) {
            $h->setCellValue([1, $fila], $nombre);
            foreach (['activo', 'pasivo', 'patrimonio', 'cuadre'] as $i => $k) {
                isset($v[$k]) && $this->monto($h, $i + 2, $fila, (float) $v[$k], self::MONTO);
            }
            isset($v['endeudamiento']) && $this->monto($h, 6, $fila, (float) $v['endeudamiento'], '0.0"%"');
            $h->setCellValue([7, $fila], $v['estado'] ?? '');
            $fuerte && $h->getStyle([1, $fila, 7, $fila])->getFont()->setBold(true);
            $fila++;
        };
        foreach ($d['columnas'] as $c) {
            $linea($c['nombre'], $c);
        }
        $d['eliminaciones'] && $linea('Eliminaciones (saldos entre vinculadas)', $d['eliminaciones']);
        $d['grupo'] && $linea('Grupo (gerencial)', $d['grupo'], true);
        $this->avisos($h, $fila + 1, $d['avisos']);
        $this->ancho($h, 7);

        return ['Situación financiera', $d['fecha'] ? 'Al '.date('d/m/Y', strtotime($d['fecha'])) : 'Sin balances registrados', 'situacion-financiera-'.($d['fecha'] ?? 'sin-datos')];
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function flujoEfectivo(Worksheet $h, User $u, int $anio, ?int $empresa): array
    {
        $d = $this->flujo->generar($u, $anio, $empresa);
        $this->encabezado($h, 5, array_merge(['Concepto'], $d['meses'], ['Total']));
        $h->setCellValue([1, 6], 'Estado de la información');
        foreach ($d['estados'] as $i => $e) {
            $h->setCellValue([$i + 2, 6], $e);
        }
        $fila = 7;
        foreach (['operacion' => 'Operación', 'financiamiento' => 'Financiamiento', 'grupo' => 'Entre empresas del grupo'] as $k => $titulo) {
            $h->setCellValue([1, $fila], $titulo)->getStyle([1, $fila, 14, $fila])->getFont()->setBold(true);
            $h->getStyle([1, $fila, 14, $fila])->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEF2F7');
            $fila++;
            foreach ($d[$k]['lineas'] as $l) {
                $this->fila($h, $fila++, '   '.$l['nombre'], $l['valores'], $l['total']);
            }
            $this->fila($h, $fila, 'Flujo neto — '.mb_strtolower($titulo), $d[$k]['neto'], $d[$k]['total'], true);
            $fila += 2;
        }
        $this->fila($h, $fila, 'Variación neta de efectivo', $d['variacion'], $d['variacion_total'], true);
        $this->avisos($h, $fila + 2, $d['avisos']);
        $this->ancho($h, 14);

        return ['Flujo de efectivo', 'Año '.$anio, 'flujo-efectivo-'.$anio];
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function crucesTesoreria(Worksheet $h, User $u, ?string $fecha, ?int $empresa): array
    {
        $d = $this->cruces->generar($u, $fecha, $empresa);
        abort_if($d['sin_acceso'], 403, 'Su perfil no puede ver los registros de Tesorería');
        $this->encabezado($h, 5, ['Empresa', 'Cruce', 'Contabilidad', 'Tesorería', 'Diferencia', 'Resultado', 'Nota']);
        $fila = 6;
        foreach ($d['empresas'] as $e) {
            foreach ($e['cruces'] as $c) {
                $h->setCellValue([1, $fila], $e['nombre'])->setCellValue([2, $fila], $c['nombre']);
                foreach (['contable', 'tesoreria', 'diferencia'] as $i => $k) {
                    $c[$k] !== null && $this->monto($h, $i + 3, $fila, (float) $c[$k], self::MONTO);
                }
                $h->setCellValue([6, $fila], $c['estado'])->setCellValue([7, $fila], $c['nota'] ?? '');
                $fila++;
            }
        }
        $this->ancho($h, 7);

        return ['Cruce con Tesorería', $d['fecha'] ? 'Balance al '.date('d/m/Y', strtotime($d['fecha'])).' · diferencia mayor a S/ '.CrucesTesoreria::TOLERANCIA.' = Difiere' : 'Sin balances registrados', 'cruce-tesoreria-'.($d['fecha'] ?? 'sin-datos')];
    }

    /** @param list<float> $valores */
    private function fila(Worksheet $h, int $fila, string $nombre, array $valores, float $total, bool $fuerte = false): void
    {
        $h->setCellValue([1, $fila], $nombre);
        foreach ($valores as $i => $v) {
            $this->monto($h, $i + 2, $fila, (float) $v, self::MONTO);
        }
        $this->monto($h, count($valores) + 2, $fila, $total, self::MONTO);
        $fuerte && $h->getStyle([1, $fila, count($valores) + 2, $fila])->getFont()->setBold(true);
    }

    /** @param list<string> $textos */
    private function encabezado(Worksheet $h, int $fila, array $textos): void
    {
        foreach ($textos as $i => $t) {
            $h->setCellValue([$i + 1, $fila], $t);
        }
        $r = $h->getStyle([1, $fila, count($textos), $fila]);
        $r->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $r->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0B1F3A');
        $r->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
        $h->freezePane([2, $fila + 1]);
    }

    private function monto(Worksheet $h, int $col, int $fila, float $v, string $formato): void
    {
        $h->setCellValue([$col, $fila], $v)->getStyle([$col, $fila])->getNumberFormat()->setFormatCode($formato);
    }

    /** @param list<string> $avisos */
    private function avisos(Worksheet $h, int $fila, array $avisos): void
    {
        foreach ($avisos as $i => $a) {
            $h->setCellValue([1, $fila + $i], 'Aviso: '.$a)->getStyle([1, $fila + $i])->getFont()->getColor()->setRGB('9A5B00');
        }
    }

    private function ancho(Worksheet $h, int $columnas): void
    {
        $h->getColumnDimensionByColumn(1)->setWidth(46);
        foreach (range(2, $columnas) as $i) {
            $h->getColumnDimensionByColumn($i)->setWidth($columnas > 9 ? 13 : 20);
        }
    }
}

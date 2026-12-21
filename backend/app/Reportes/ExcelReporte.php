<?php

namespace App\Reportes;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Excel de un reporte: encabezado con los datos de control (periodo, fecha, fuente, responsable, validación), columnas y filas. */
final class ExcelReporte
{
    /**
     * @param  array<string, mixed>  $reporte
     * @param  array<string, string>  $meta
     */
    public function descargar(string $clave, array $reporte, array $meta): StreamedResponse
    {
        $libro = new Spreadsheet;
        $h = $libro->getActiveSheet()->setTitle(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', '', $reporte['titulo']), 0, 31));
        $h->setCellValue('A1', $reporte['titulo'])->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $fila = 2;
        foreach ($meta as $k => $v) {
            $h->setCellValue([1, $fila++], "$k: $v");
        }
        $fila++;
        foreach ($reporte['columnas'] as $i => $c) {
            $h->setCellValue([$i + 1, $fila], $c['titulo']);
        }
        $h->getStyle([1, $fila, count($reporte['columnas']), $fila])->getFont()->setBold(true);
        $fila++;
        foreach ($reporte['filas'] as $f) {
            foreach ($reporte['columnas'] as $i => $c) {
                $v = $f[$c['clave']] ?? null;
                if (is_string($v) && preg_match('/^[=+\-@]/', $v)) {
                    $h->setCellValueExplicit([$i + 1, $fila], $v, DataType::TYPE_STRING);
                } else {
                    $h->setCellValue([$i + 1, $fila], $v);
                }
                if ($c['tipo'] === 'moneda' && $v !== null) {
                    $h->getStyle([$i + 1, $fila])->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                }
            }
            $fila++;
        }
        foreach (range(1, count($reporte['columnas'])) as $i) {
            $h->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), "reporte-$clave-".now()->format('Ymd').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}

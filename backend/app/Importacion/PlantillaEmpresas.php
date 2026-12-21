<?php

namespace App\Importacion;

use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Plantilla vacía para dar de alta empresas: la hoja «Empresas» con las mismas columnas que lee el Importador
 * (encabezados en la fila 7, datos desde la 8). Las columnas con lista cerrada llevan desplegable.
 */
final class PlantillaEmpresas
{
    /** columna => [encabezado, ancho, opciones de la lista (opcional)] */
    private const COLUMNAS = [
        'B' => ['RUC (11 dígitos)*', 16],
        'C' => ['Razón social*', 34],
        'D' => ['Nombre comercial', 26],
        'E' => ['Actividad', 28],
        'F' => ['Estado del RUC', 20, ['Activo', 'Suspensión temporal', 'Baja', 'Por verificar']],
        'G' => ['Fecha de constitución (dd/mm/aaaa)', 20],
        'H' => ['Capital social (S/)', 16],
        'I' => ['Régimen tributario', 20],
        'J' => ['Régimen laboral', 20],
        'K' => ['Representante legal', 26],
        'L' => ['Domicilio fiscal', 34],
        'M' => ['Clientes', 14, ['Internos', 'Externos', 'Ambos', 'Por verificar']],
        'N' => ['Costo administrativo mensual (S/)', 18],
        'O' => ['Sustento', 24],
        'P' => ['Observaciones', 30],
        'Q' => ['Condición tributaria', 18, ['Habido', 'No habido', 'No hallado', 'Por verificar']],
        'R' => ['Gerente', 24],
        'S' => ['Sedes', 24],
        'T' => ['Servicios que presta', 28],
        'U' => ['Servicios que recibe', 28],
        'V' => ['Costo tributario mensual (S/)', 18],
        'W' => ['Costo laboral mensual (S/)', 18],
        'X' => ['Licencias y permisos', 28],
        'Y' => ['Contratos empresariales', 28],
        'Z' => ['Estado operativo', 18, ['Operativa', 'En implementación', 'Inactiva', 'Por verificar']],
        'AA' => ['Última revisión (dd/mm/aaaa)', 18],
        'AB' => ['Vence licencias (dd/mm/aaaa)', 18],
    ];

    private const FILAS_CON_LISTA = 500;

    public function libro(): Spreadsheet
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Empresas');

        $hoja->setCellValue('B2', 'Plantilla de carga de empresas · Gestión Zurzam');
        $hoja->getStyle('B2')->getFont()->setBold(true)->setSize(14);
        $hoja->setCellValue('B3', 'Escriba una empresa por fila desde la fila 8. Las columnas con * son obligatorias. No use fórmulas ni cambie los encabezados de la fila 7.');
        $hoja->setCellValue('B4', 'El RUC va como texto de 11 dígitos y no se puede repetir. Las columnas con lista (estado, clientes, condición) muestran sus opciones al elegir la celda.');
        $hoja->setCellValue('B5', 'Después de llenarla, súbala en Importación: primero se revisa y solo si no hay errores se carga.');
        $hoja->getStyle('B3:B5')->getFont()->setColor(new Color('FF475569'));

        foreach (self::COLUMNAS as $col => [$titulo, $ancho]) {
            $hoja->setCellValue($col.Importador::FILA_ENCABEZADO, $titulo);
            $hoja->getColumnDimension($col)->setWidth($ancho);
        }
        $ultima = array_key_last(self::COLUMNAS);
        $encabezado = $hoja->getStyle('B'.Importador::FILA_ENCABEZADO.':'.$ultima.Importador::FILA_ENCABEZADO);
        $encabezado->getFont()->setBold(true)->setColor(new Color('FFFFFFFF'));
        $encabezado->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF0B2A4A');
        $encabezado->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $hoja->getRowDimension(Importador::FILA_ENCABEZADO)->setRowHeight(34);
        $hoja->freezePane('D'.(Importador::FILA_ENCABEZADO + 1));

        $primera = Importador::FILA_ENCABEZADO + 1;
        $hoja->getStyle('B'.$primera.':B'.(self::FILAS_CON_LISTA))->getNumberFormat()->setFormatCode('@');
        foreach (self::COLUMNAS as $col => $definicion) {
            $opciones = $definicion[2] ?? null;
            if ($opciones === null) {
                continue;
            }
            $regla = new DataValidation;
            $regla->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)
                ->setErrorTitle('Valor no válido')->setError('Elija una de las opciones de la lista.')
                ->setFormula1('"'.implode(',', $opciones).'"');
            for ($f = $primera; $f <= self::FILAS_CON_LISTA; $f++) {
                $hoja->getCell($col.$f)->setDataValidation(clone $regla);
            }
        }

        return $libro;
    }

    public function guardar(string $ruta): void
    {
        (new Xlsx($this->libro()))->save($ruta);
    }
}

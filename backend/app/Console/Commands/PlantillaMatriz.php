<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Agrega a la hoja «Empresas» de la plantilla las columnas de la ficha completa (Q a AA),
 * con el mismo formato que el resto de encabezados y listas desplegables en los campos de opción.
 */
class PlantillaMatriz extends Command
{
    protected $signature = 'plantilla:matriz {entrada : Excel actual de la Matriz Maestra} {salida : Archivo nuevo a generar}';

    protected $description = 'Amplía la hoja Empresas de la plantilla con las columnas de la ficha completa';

    private const NUEVAS = [
        'Q' => ['Condición tributaria (Habido / No habido / No hallado / Por verificar)', 30, ['Habido', 'No habido', 'No hallado', 'Por verificar']],
        'R' => ['Gerente', 26, null],
        'S' => ['Sedes', 26, null],
        'T' => ['Servicios que presta', 38, null],
        'U' => ['Servicios que recibe', 38, null],
        'V' => ['Costo tributario y contable mensual (S/)', 20, null],
        'W' => ['Costo laboral de estructura mensual (S/)', 20, null],
        'X' => ['Licencias y permisos', 38, null],
        'Y' => ['Contratos empresariales', 38, null],
        'Z' => ['Estado operativo (Operativa / En implementación / Inactiva / Por verificar)', 26, ['Operativa', 'En implementación', 'Inactiva', 'Por verificar']],
        'AA' => ['Fecha de última revisión (dd/mm/aaaa)', 20, null],
        'AB' => ['Vencimiento de licencias (dd/mm/aaaa)', 20, null],
    ];

    public function handle(): int
    {
        $libro = IOFactory::load($this->argument('entrada'));
        $h = $libro->getSheetByName('Empresas');
        if (! $h) {
            $this->error('El archivo no tiene la hoja «Empresas».');

            return self::FAILURE;
        }
        $ultima = max($h->getHighestRow(), 207);
        foreach (self::NUEVAS as $col => [$titulo, $ancho, $lista]) {
            $h->setCellValue($col.'7', $titulo);
            $h->duplicateStyle($h->getStyle('P7'), $col.'7');
            $h->getColumnDimension($col)->setWidth($ancho);
            if (in_array($col, ['V', 'W'], true)) {
                $h->getStyle("{$col}8:{$col}{$ultima}")->getNumberFormat()->setFormatCode('#,##0.00');
            }
            if (in_array($col, ['AA', 'AB'], true)) {
                $h->getStyle("{$col}8:{$col}{$ultima}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            }
            if ($lista) {
                $dv = $h->getCell($col.'8')->getDataValidation();
                $dv->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(false)->setShowErrorMessage(true)
                    ->setErrorTitle('Valor no válido')->setError('Elija un valor de la lista.')->setFormula1('"'.implode(',', $lista).'"');
                for ($f = 9; $f <= $ultima; $f++) {
                    $h->getCell($col.$f)->setDataValidation(clone $dv);
                }
            }
        }
        IOFactory::createWriter($libro, 'Xlsx')->save($this->argument('salida'));
        $this->info('Plantilla generada: '.$this->argument('salida'));

        return self::SUCCESS;
    }
}

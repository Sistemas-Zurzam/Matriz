<?php

namespace App\Registros;

use App\Models\Auditoria;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Descarga en Excel lo que muestra la tabla (mismos filtros y búsqueda). */
final class ExportadorExcel
{
    private const MAX_FILAS = 20000;

    public function descargar(array $def, string $recurso, Builder $consulta, User $usuario): StreamedResponse
    {
        $campos = array_map(fn ($k) => EsquemaFormulario::campo($k, $def['reglas'][$k]), array_keys($def['reglas']));
        $calc = EsquemaFormulario::esquema($usuario)[$recurso]['calculados'];
        $empresas = Empresa::pluck('razon_social', 'id');

        $libro = new Spreadsheet();
        $h = $libro->getActiveSheet()->setTitle(mb_substr(Recursos::TITULOS[$recurso], 0, 31));
        $titulos = array_merge(array_column($campos, 'etiqueta'), array_column($calc, 'etiqueta'), ['Estado']);
        foreach ($titulos as $i => $t) {
            $h->setCellValue([$i + 1, 1], $t);
        }
        $h->getStyle([1, 1, count($titulos), 1])->getFont()->setBold(true);

        $fila = 2;
        foreach ($consulta->limit(self::MAX_FILAS)->get() as $x) {
            $c = 1;
            foreach ($campos as $f) {
                // Marca, área y centro de costo se exportan por nombre (el modelo lo expone sin el sufijo _id).
                $origen = in_array($f['tipo'], ['marca', 'departamento', 'centro_costo'], true) ? substr($f['clave'], 0, -3) : $f['clave'];
                $this->celda($h, $c++, $fila, $this->valor($x->{$origen}, $f['tipo'], $empresas));
            }
            foreach ($calc as $f) {
                $h->setCellValue([$c++, $fila], $x->{$f['clave']} === null ? null : (float) $x->{$f['clave']});
            }
            $h->setCellValue([$c, $fila++], $x->estado);
        }
        foreach (range(1, count($titulos)) as $i) {
            $h->getColumnDimensionByColumn($i)->setAutoSize(true);
        }
        Auditoria::registrar('exportar', $recurso, null, ['filas' => $fila - 2]);

        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), $recurso.'-'.now()->format('Ymd').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function valor(mixed $v, string $tipo, $empresas): mixed
    {
        return match ($tipo) {
            'empresa' => $empresas[$v] ?? $v,
            'bool' => $v === null ? null : ($v ? 'Sí' : 'No'),
            'numero', 'entero' => $v === null ? null : (float) $v,
            default => $v,
        };
    }

    /** Evita que Excel interprete texto como fórmula (=, +, -, @). */
    private function celda($h, int $col, int $fila, mixed $v): void
    {
        is_string($v) && preg_match('/^[=+\-@]/', $v)
            ? $h->setCellValueExplicit([$col, $fila], $v, DataType::TYPE_STRING)
            : $h->setCellValue([$col, $fila], $v);
    }
}

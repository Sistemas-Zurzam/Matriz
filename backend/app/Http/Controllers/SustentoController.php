<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Registros\AccesoRecursos;
use App\Registros\Adjuntos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Archivo de sustento de un registro: PDF, imagen, Excel o Word, hasta 10 MB. */
class SustentoController extends Controller
{
    public function __construct(private readonly AccesoRecursos $acceso, private readonly Adjuntos $adjuntos) {}

    public function subir(Request $r, string $recurso, int $id): JsonResponse
    {
        $reg = $this->editable($r, $recurso, $id);
        $r->validate(['archivo' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,xlsx,xls,docx,doc']], [
            'archivo.max' => 'El archivo no debe pesar más de 10 MB.',
            'archivo.mimes' => 'Solo se permiten archivos PDF, imagen (JPG o PNG), Excel o Word.',
            'archivo.required' => 'Seleccione un archivo.',
        ]);
        $nombre = $this->adjuntos->guardar($reg, $r->file('archivo'), $recurso);
        Auditoria::registrar('adjuntar', $recurso, $id, ['archivo' => $nombre]);

        return response()->json($reg->fresh());
    }

    public function descargar(Request $r, string $recurso, int $id)
    {
        $def = $this->acceso->recurso($r->user(), $recurso, 'ver');
        $reg = $this->acceso->buscar($r->user(), $def, $recurso, $id);
        $ruta = $this->adjuntos->ruta($reg);
        abort_unless($ruta, 404, 'Este registro no tiene archivo de sustento');

        return Storage::download($ruta, $reg->sustento_nombre ?: basename($ruta));
    }

    public function quitar(Request $r, string $recurso, int $id): JsonResponse
    {
        $reg = $this->editable($r, $recurso, $id);
        $this->adjuntos->quitar($reg);
        Auditoria::registrar('quitar_archivo', $recurso, $id);

        return response()->json($reg->fresh());
    }

    private function editable(Request $r, string $recurso, int $id)
    {
        $def = $this->acceso->recurso($r->user(), $recurso, 'escribir');
        $reg = $this->acceso->buscar($r->user(), $def, $recurso, $id);
        abort_if($reg->estaBloqueado(), 409, 'Un registro en revisión, aprobado o validado no se edita. Pida que lo reabran u observen.');

        return $reg;
    }
}

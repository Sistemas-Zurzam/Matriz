<?php

namespace App\Http\Controllers;

use App\Importacion\LectorRuc;
use App\Models\Auditoria;
use App\Registros\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Lee una ficha o consulta RUC en PDF y devuelve datos sugeridos para el formulario. No guarda nada. */
class RucPdfController extends Controller
{
    public function __invoke(Request $r): JsonResponse
    {
        abort_unless(Permisos::puedeEscribir($r->user(), 'empresas'), 403, 'Su perfil no registra empresas');
        $r->validate(['archivo' => ['required', 'file', 'mimes:pdf', 'max:5120']], [
            'archivo.required' => 'Seleccione el PDF de la ficha RUC.', 'archivo.mimes' => 'El archivo debe ser un PDF.', 'archivo.max' => 'El PDF no debe pesar más de 5 MB.',
        ]);

        try {
            $texto = LectorRuc::texto($r->file('archivo')->getRealPath());
        } catch (\Throwable) {
            return response()->json(['campos' => [], 'avisos' => ['No se pudo leer el PDF. Si es un escaneo o una foto, llene el formulario a mano.']]);
        }
        if (mb_strlen(trim($texto)) < 30) {
            return response()->json(['campos' => [], 'avisos' => ['El PDF no tiene texto (parece un escaneo o una imagen). Llene el formulario a mano.']]);
        }
        $res = LectorRuc::leer($texto);
        if (! $res['campos']) {
            $res['avisos'][] = 'No se reconoció el formato de ficha RUC. Llene el formulario a mano.';
        }
        Auditoria::registrar('leer_ficha_ruc', 'empresas', null, ['campos' => array_keys($res['campos'])]);

        return response()->json($res);
    }
}

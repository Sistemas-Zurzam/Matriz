<?php

namespace App\Http\Controllers;

use App\Importacion\Importador;
use App\Importacion\PlantillaEmpresas;
use App\Models\Auditoria;
use App\Models\Importacion;
use App\Registros\Permisos;
use App\Registros\Recursos;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Exception;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportacionController extends Controller
{
    public function index(Request $r): JsonResponse
    {
        $q = Importacion::with('user:id,name')->latest('id')->limit(30);
        if (! Permisos::esTotal($r->user())) {
            $q->where('user_id', $r->user()->id);
        }

        return response()->json($q->get(['id', 'user_id', 'archivo', 'resumen', 'revertida_at', 'created_at']));
    }

    /** Plantilla vacía para dar de alta empresas; solo quien puede crearlas la descarga. */
    public function plantillaEmpresas(Request $r, PlantillaEmpresas $plantilla): StreamedResponse
    {
        abort_unless(Permisos::puede($r->user(), 'empresas', 'crear'), 403, 'Su perfil no puede cargar empresas');

        return response()->streamDownload(function () use ($plantilla) {
            $ruta = tempnam(sys_get_temp_dir(), 'pe');
            $plantilla->guardar($ruta);
            readfile($ruta);
            unlink($ruta);
        }, 'plantilla_empresas.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** simular=1 valida sin guardar; sin él, guarda solo si no hay ni un error. */
    public function store(Request $r, Importador $imp): JsonResponse
    {
        $r->validate(['archivo' => ['required', 'file', 'mimes:xlsx', 'max:10240'], 'simular' => ['nullable', 'boolean']]);
        $simular = $r->boolean('simular');
        $archivo = $r->file('archivo');

        try {
            $res = $imp->procesar($archivo->getRealPath(), $r->user(), $simular);
        } catch (Exception) {
            abort(422, 'No se pudo leer el archivo. Verifique que sea la plantilla Excel (.xlsx) sin protección.');
        }

        if (! $simular && $res['ok'] && $res['total_creadas'] > 0) {
            $resumen = collect($res['hojas'])->mapWithKeys(fn ($h) => [$h['hoja'] => $h['creadas']])->all();
            $lote = Importacion::create(['user_id' => $r->user()->id, 'archivo' => $archivo->getClientOriginalName(), 'resumen' => $resumen, 'ids' => $res['ids']]);
            Auditoria::registrar('importar', null, $lote->id, ['archivo' => $lote->archivo, 'creadas' => $resumen]);
            $res['importacion_id'] = $lote->id;
        }
        unset($res['ids']);

        return response()->json($res);
    }

    /** Deshace un lote completo, siempre que nada de él haya sido validado ni tenga datos que dependan de él. */
    public function revertir(Request $r, int $id): JsonResponse
    {
        $lote = Importacion::findOrFail($id);
        abort_unless(Permisos::esTotal($r->user()) || $lote->user_id === $r->user()->id, 403, 'Solo Gerencia o quien cargó el archivo puede revertirlo');
        abort_if($lote->revertida_at, 409, 'Este lote ya fue revertido');

        $orden = array_reverse(array_keys(Recursos::recursos()));      // primero lo dependiente, al final empresas
        try {
            DB::transaction(function () use ($lote, $orden) {
                foreach ($orden as $recurso) {
                    $ids = $lote->ids[$recurso] ?? [];
                    if (! $ids) {
                        continue;
                    }
                    $modelo = Recursos::get($recurso)['modelo'];
                    abort_if($modelo::whereIn('id', $ids)->where('estado', 'Validado')->exists(), 409, "Hay registros validados en «{$recurso}»; reábralos antes de revertir.");
                    $modelo::whereIn('id', $ids)->delete();
                }
                $lote->forceFill(['revertida_at' => now()])->save();
            });
        } catch (QueryException) {
            abort(409, 'Hay registros posteriores que dependen de esta carga (por ejemplo, movimientos de una empresa importada). Elimínelos primero.');
        }
        Auditoria::registrar('importar_revertir', null, $id, ['archivo' => $lote->archivo]);

        return response()->json(['message' => 'Carga revertida']);
    }
}

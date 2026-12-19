<?php

namespace App\Http\Controllers;

use App\Alertas\Alertas;
use App\Models\Auditoria;
use App\Registros\AccesoRecursos;
use App\Registros\Recursos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Validación de registros: quien tiene el permiso «validar» del módulo (nunca sobre lo que registró él mismo) valida y reabre. */
class ValidacionController extends Controller
{
    public function __construct(private readonly AccesoRecursos $acceso) {}

    public function validar(Request $r, string $recurso, int $id): JsonResponse
    {
        abort_if(Recursos::sinValidacion($recurso), 404, 'Este registro no pasa por validación');
        $def = $this->acceso->recurso($r->user(), $recurso, 'validar');
        $reg = $this->acceso->buscar($r->user(), $def, $recurso, $id);
        abort_if($reg->creado_por === $r->user()->id, 403, 'No puede validar un registro que usted mismo registró');
        abort_if($reg->estado === 'Observado', 409, 'El registro está observado: debe corregirse y volver a revisión');
        abort_if($reg->esValidado(), 409, 'El registro ya está validado');
        $reg->forceFill(['estado' => 'Validado', 'validado_por' => $r->user()->id])->save();
        Alertas::cerrarDe('OBS', "$recurso:$id", $r->user()->id);
        Auditoria::registrar('validar', $recurso, $id);

        return response()->json($reg->fresh(['creador', 'validador']));
    }

    public function reabrir(Request $r, string $recurso, int $id): JsonResponse
    {
        abort_if(Recursos::sinValidacion($recurso), 404, 'Este registro no pasa por validación');
        $def = $this->acceso->recurso($r->user(), $recurso, 'validar');
        $r->validate(['motivo' => ['required', 'string', 'min:10', 'max:500']]);
        $reg = $this->acceso->buscar($r->user(), $def, $recurso, $id);
        $reg->forceFill(['estado' => 'Registrado', 'validado_por' => null])->save();
        Auditoria::registrar('reabrir', $recurso, $id, ['motivo' => $r->input('motivo')]);

        return response()->json($reg->fresh(['creador', 'validador']));
    }
}

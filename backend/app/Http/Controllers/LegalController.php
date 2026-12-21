<?php

namespace App\Http\Controllers;

use App\Legal\ResumenLegal;
use App\Models\ChecklistLegal;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Legal y contingencias: resumen de expedientes y checklist de cumplimiento. El detalle es el registro «Expedientes y contingencias». */
class LegalController extends Controller
{
    public function resumen(Request $r, ResumenLegal $resumen): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'legal', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate(['empresa_id' => ['nullable', 'integer']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($resumen->generar($r->user(), isset($f['empresa_id']) ? (int) $f['empresa_id'] : null));
    }

    /** Registra la respuesta del abogado a un requisito. */
    public function responder(Request $r): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'legal', 'editar'), 403, 'Su perfil no tiene permiso para esta acción');
        $f = $r->validate([
            'empresa_id' => ['required', 'integer', 'exists:empresas,id'],
            'requisito' => ['required', Rule::in(ChecklistLegal::REQUISITOS)],
            'respuesta' => ['required', Rule::in(ChecklistLegal::RESPUESTAS)],
        ]);
        abort_unless(Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        ChecklistLegal::updateOrCreate(['empresa_id' => $f['empresa_id'], 'requisito' => $f['requisito']], ['respuesta' => $f['respuesta'], 'actualizado_por' => $r->user()->id]);

        return response()->json(['ok' => true]);
    }
}

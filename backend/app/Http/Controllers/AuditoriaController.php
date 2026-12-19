<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditoriaController extends Controller
{
    public function index(Request $r): JsonResponse
    {
        $q = Auditoria::with('user:id,name,email')->latest('id');
        foreach (['accion', 'recurso', 'user_id'] as $f) {
            $r->filled($f) && $q->where($f, $r->query($f));
        }

        return response()->json($q->paginate(min((int) $r->query('por_pagina', 15), 200)));
    }

    /** Verifica la cadena de hashes y deja constancia de que se verificó. */
    public function verificar(): JsonResponse
    {
        $r = Auditoria::verificar();
        Auditoria::registrar('bitacora_verificada', null, null, ['integra' => $r['integra'], 'revisadas' => $r['revisadas'], 'rota_en' => $r['rota_en']]);

        return response()->json($r);
    }
}

<?php

namespace App\Http\Controllers;

use App\Registros\EsquemaFormulario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EsquemaController extends Controller
{
    public function __invoke(Request $r): JsonResponse
    {
        return response()->json(EsquemaFormulario::esquema($r->user()));
    }
}

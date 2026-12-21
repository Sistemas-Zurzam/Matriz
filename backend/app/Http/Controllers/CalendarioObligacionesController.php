<?php

namespace App\Http\Controllers;

use App\Calendario\CalendarioObligaciones;
use App\Registros\Alcance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/** Calendario corporativo de obligaciones: consolida los vencimientos de todas las áreas que el perfil puede ver. Listado paginado de a 15. */
class CalendarioObligacionesController extends Controller
{
    private const POR_PAGINA = 15;

    public function __invoke(Request $r, CalendarioObligaciones $calendario): JsonResponse
    {
        $f = $r->validate([
            'empresa_id' => ['nullable', 'integer'], 'tipo' => ['nullable', Rule::in(CalendarioObligaciones::TIPOS)],
            'mostrar' => ['nullable', Rule::in(['alerta', 'vencidos', 'todos'])], 'pagina' => ['nullable', 'integer', 'min:1'],
        ]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        $todos = $calendario->eventos($r->user(), isset($f['empresa_id']) ? (int) $f['empresa_id'] : null);
        $tipos = array_values(array_unique(array_column($todos, 'tipo')));
        $filtrados = array_values(array_filter($todos, fn ($e) => (empty($f['tipo']) || $e['tipo'] === $f['tipo'])
            && match ($f['mostrar'] ?? 'alerta') {
                'vencidos' => $e['dias'] < 0, 'todos' => true, default => $e['alerta'] !== 'Programado'
            }));

        $pagina = (int) ($f['pagina'] ?? 1);
        $p = new LengthAwarePaginator(array_slice($filtrados, ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA), count($filtrados), self::POR_PAGINA, $pagina);

        return response()->json($p->toArray() + ['totales' => $calendario->totales($todos), 'tipos' => $tipos, 'alertas' => CalendarioObligaciones::ALERTAS]);
    }
}

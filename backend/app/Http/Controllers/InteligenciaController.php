<?php

namespace App\Http\Controllers;

use App\Alertas\Alertas;
use App\Inteligencia\Recomendaciones;
use App\Models\Auditoria;
use App\Registros\Alcance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/** Inteligencia gerencial: recomendaciones calculadas con los datos registrados. Reservada a quien valida planes de acción (Gerencia). Listado paginado de a 15. */
class InteligenciaController extends Controller
{
    private const POR_PAGINA = 15;

    public function __construct(private readonly Recomendaciones $recomendaciones) {}

    private function exigirAcceso(Request $r, ?int $empresaId): void
    {
        abort_unless(Recomendaciones::autorizado($r->user()), 403, 'Su perfil no tiene permiso para esta acción');
        abort_unless(! $empresaId || Alcance::permiteEmpresas($r->user(), [$empresaId]), 403, 'No tiene asignada esa empresa');
    }

    public function index(Request $r): JsonResponse
    {
        $f = $r->validate(['empresa_id' => ['nullable', 'integer'], 'prioridad' => ['nullable', 'in:'.implode(',', Recomendaciones::PRIORIDADES)], 'pagina' => ['nullable', 'integer', 'min:1']]);
        $this->exigirAcceso($r, $f['empresa_id'] ?? null);

        $g = $this->recomendaciones->generar($r->user(), isset($f['empresa_id']) ? (int) $f['empresa_id'] : null);
        $h = array_values(array_filter($g['hallazgos'], fn ($x) => empty($f['prioridad']) || $x['prioridad'] === $f['prioridad']));
        $pagina = (int) ($f['pagina'] ?? 1);
        $p = new LengthAwarePaginator(array_slice($h, ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA), count($h), self::POR_PAGINA, $pagina);

        return response()->json($p->toArray() + ['resumen' => $g['resumen']]);
    }

    /** Convierte un hallazgo en un plan de acción (alerta) sin duplicarlo: uno abierto por hallazgo. */
    public function plan(Request $r): JsonResponse
    {
        $d = $r->validate(['clave' => ['required', 'string', 'max:120'], 'empresa_id' => ['nullable', 'integer']]);
        $this->exigirAcceso($r, $d['empresa_id'] ?? null);

        $h = collect($this->recomendaciones->generar($r->user(), $d['empresa_id'] ?? null)['hallazgos'])->firstWhere('clave', $d['clave']);
        abort_if(! $h, 404, 'Ese hallazgo ya no aparece con los datos actuales');

        $a = Alertas::abrir('INT', $h['clave'], [
            'empresa_id' => $h['empresa_id'], 'titulo' => mb_substr($h['problema'], 0, 200), 'descripcion' => $h['datos']."\nAcción sugerida: ".$h['accion'],
            'importe' => $h['impacto'], 'creado_por' => $r->user()->id, 'responsable_id' => null,
            'fecha_limite' => Carbon::today()->addDays($h['prioridad'] === 'Crítica' ? 5 : 15)->toDateString(),
        ]);
        $a->forceFill(['prioridad' => $h['prioridad']])->save();
        Auditoria::registrar('crear', 'alertas', $a->id, ['origen' => 'inteligencia', 'clave' => $h['clave']]);

        return response()->json($a, 201);
    }
}

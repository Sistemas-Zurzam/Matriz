<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Cuenta;
use App\Models\PartidaConciliacion;
use App\Registros\AccesoRecursos;
use App\Registros\Alcance;
use App\Tesoreria\AntiguedadCuentas;
use App\Tesoreria\ConciliacionBancaria;
use App\Tesoreria\ReporteExcel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Antigüedad de cuentas, conciliación bancaria y reporte en Excel de Tesorería. */
class ReportesTesoreriaController extends Controller
{
    private const P = 'partidas-conciliacion';

    public function __construct(private readonly AccesoRecursos $acceso) {}

    private function filtros(Request $r): array
    {
        $d = $r->validate(['empresa_id' => ['nullable', 'integer', 'exists:empresas,id'], 'fecha' => ['nullable', 'date_format:Y-m-d']]);
        abort_unless(empty($d['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$d['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return [$d['empresa_id'] ?? null, $d['fecha'] ?? now()->toDateString()];
    }

    public function antiguedad(Request $r, AntiguedadCuentas $a): JsonResponse
    {
        $this->acceso->recurso($r->user(), 'cobros-pagos', 'ver');
        [$e, $f] = $this->filtros($r);

        return response()->json($a->calcular($r->user(), $e, $f));
    }

    public function conciliacion(Request $r, ConciliacionBancaria $c): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::P, 'ver');
        [$e, $f] = $this->filtros($r);

        return response()->json($c->calcular($r->user(), $e, $f));
    }

    public function excel(Request $r, ReporteExcel $x)
    {
        [$e, $f] = $this->filtros($r);

        return $x->descargar($r->user(), $e, $f);
    }

    /** Registra una partida conciliatoria. El efecto sobre la diferencia lo define el tipo; el importe va siempre positivo. */
    public function crearPartida(Request $r): JsonResponse
    {
        $def = $this->acceso->recurso($r->user(), self::P, 'crear');
        $d = $r->validate($def['reglas'] + ['cuenta_id' => $def['reglas']['cuenta_id']]);
        $this->acceso->exigirAlcance($r->user(), $d);
        $p = new PartidaConciliacion($d);
        $p->creado_por = $r->user()->id;
        $p->save();
        Auditoria::registrar('crear', self::P, $p->id);

        return response()->json($p->fresh(), 201);
    }

    /** Marca la partida como conciliada (ya figura en ambos lados) en la fecha indicada. */
    public function conciliarPartida(Request $r, int $id): JsonResponse
    {
        $def = $this->acceso->recurso($r->user(), self::P, 'editar');
        $p = $this->acceso->buscar($r->user(), $def, self::P, $id);
        $d = $r->validate(['fecha_conciliada' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$p->fecha->toDateString()]]);
        $p->forceFill(['estado_partida' => 'Conciliada', 'fecha_conciliada' => $d['fecha_conciliada']])->save();
        Auditoria::registrar('editar', self::P, $id, ['estado_partida' => 'Conciliada']);

        return response()->json($p->fresh());
    }

    public function quitarPartida(Request $r, int $id): JsonResponse
    {
        $def = $this->acceso->recurso($r->user(), self::P, 'eliminar');
        $p = $this->acceso->buscar($r->user(), $def, self::P, $id);
        $p->delete();
        Auditoria::registrar('eliminar', self::P, $id, $p->only(['cuenta_id', 'tipo', 'concepto', 'importe']));

        return response()->json(['message' => 'Eliminada']);
    }
}

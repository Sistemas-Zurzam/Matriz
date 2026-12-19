<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Cuenta;
use App\Models\Importacion;
use App\Models\MovimientoBancario;
use App\Models\ReglaCategoria;
use App\Registros\AccesoRecursos;
use App\Registros\Alcance;
use App\Tesoreria\Categorizador;
use App\Tesoreria\ExtractoBancario;
use App\Tesoreria\FlujoCajaDiario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Flujo de caja diario por cuenta y mes: consulta, carga del extracto, clasificación por reglas y cierre del periodo. */
class FlujoCajaController extends Controller
{
    private const R = 'movimientos-bancarios';

    public function __construct(private readonly AccesoRecursos $acceso) {}

    private function cuenta(Request $r, int $id): Cuenta
    {
        return Alcance::aplicar(Cuenta::query(), 'cuentas', $r->user())->findOrFail($id);
    }

    public function show(Request $r, FlujoCajaDiario $flujo): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'ver');
        $d = $r->validate(['cuenta_id' => ['required', 'integer'], 'periodo' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        $res = $flujo->calcular($this->cuenta($r, $d['cuenta_id']), $d['periodo']);
        $res['categorias'] = [
            'ingreso' => MovimientoBancario::CATEGORIAS_INGRESO, 'egreso' => MovimientoBancario::CATEGORIAS_EGRESO,
            'otras' => ReglaCategoria::distinct()->pluck('categoria')->merge(MovimientoBancario::whereNotNull('categoria')->distinct()->pluck('categoria'))
                ->diff(array_merge(MovimientoBancario::CATEGORIAS_INGRESO, MovimientoBancario::CATEGORIAS_EGRESO))->unique()->values()->all(),
        ];

        return response()->json($res);
    }

    /** Carga el extracto del banco. `simular=1` solo valida. */
    public function importar(Request $r, ExtractoBancario $extracto): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'crear');
        $d = $r->validate(['archivo' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'], 'cuenta_id' => ['required', 'integer'], 'simular' => ['nullable', 'boolean']]);
        $cuenta = $this->cuenta($r, $d['cuenta_id']);
        $archivo = $r->file('archivo');
        try {
            $res = $extracto->procesar($archivo->getRealPath(), $archivo->getClientOriginalExtension(), $cuenta, $r->user(), $r->boolean('simular'));
        } catch (\PhpOffice\PhpSpreadsheet\Exception) {
            abort(422, 'No se pudo leer el archivo. Use un Excel (.xlsx) o CSV sin protección.');
        }
        if (! $r->boolean('simular') && $res['creadas'] > 0) {
            $lote = Importacion::create(['user_id' => $r->user()->id, 'archivo' => $archivo->getClientOriginalName(), 'resumen' => ['Extracto '.$cuenta->nombre => $res['creadas']], 'ids' => [self::R => $res['ids']]]);
            Auditoria::registrar('importar', null, $lote->id, ['archivo' => $lote->archivo, 'creadas' => $res['creadas']]);
            $res['importacion_id'] = $lote->id;
        }
        unset($res['ids']);

        return response()->json($res);
    }

    /** Aplica las reglas vigentes a los movimientos sin categoría de la cuenta y mes (no pisa lo que ya tiene categoría). */
    public function clasificar(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'editar');
        $d = $r->validate(['cuenta_id' => ['required', 'integer'], 'periodo' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        $cuenta = $this->cuenta($r, $d['cuenta_id']);
        $cat = new Categorizador();
        $n = 0;
        foreach (MovimientoBancario::where('cuenta_id', $cuenta->id)->where('estado', '!=', 'Validado')->whereNull('categoria')->where('fecha', 'like', $d['periodo'].'-%')->get() as $m) {
            if ($c = $cat->para($m->concepto)) {
                $m->forceFill(['categoria' => $c])->save();
                $n++;
            }
        }
        Auditoria::registrar('editar', self::R, null, ['clasificados' => $n, 'cuenta' => $cuenta->id, 'periodo' => $d['periodo']]);

        return response()->json(['clasificados' => $n]);
    }

    /** Valida todos los movimientos del mes. Solo si cuadra con el extracto y no queda nada sin categoría. */
    public function cerrar(Request $r, FlujoCajaDiario $flujo): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'validar');
        $d = $r->validate(['cuenta_id' => ['required', 'integer'], 'periodo' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        $cuenta = $this->cuenta($r, $d['cuenta_id']);
        $c = $flujo->calcular($cuenta, $d['periodo'])['cuadre'];
        abort_unless($c['puede_cerrar'], 422, 'No se puede cerrar el periodo: el flujo debe cuadrar con el saldo del extracto y no quedar movimientos sin categoría.');
        $validados = $propios = 0;
        foreach (MovimientoBancario::where('cuenta_id', $cuenta->id)->where('estado', '!=', 'Validado')->where('fecha', 'like', $d['periodo'].'-%')->get() as $m) {
            if ($m->creado_por === $r->user()->id) {
                $propios++;

                continue;
            }
            $m->forceFill(['estado' => 'Validado', 'validado_por' => $r->user()->id])->save();
            $validados++;
        }
        Auditoria::registrar('validar', self::R, null, ['cuenta' => $cuenta->id, 'periodo' => $d['periodo'], 'validados' => $validados]);

        return response()->json(['validados' => $validados, 'propios_sin_validar' => $propios]);
    }

    public function reabrir(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'validar');
        $d = $r->validate(['cuenta_id' => ['required', 'integer'], 'periodo' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'motivo' => ['required', 'string', 'min:10', 'max:500']]);
        $cuenta = $this->cuenta($r, $d['cuenta_id']);
        $n = MovimientoBancario::where('cuenta_id', $cuenta->id)->where('estado', 'Validado')->where('fecha', 'like', $d['periodo'].'-%')->update(['estado' => 'Registrado', 'validado_por' => null]);
        Auditoria::registrar('reabrir', self::R, null, ['cuenta' => $cuenta->id, 'periodo' => $d['periodo'], 'motivo' => $d['motivo'], 'reabiertos' => $n]);

        return response()->json(['reabiertos' => $n]);
    }
}

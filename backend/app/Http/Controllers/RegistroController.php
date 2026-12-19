<?php

namespace App\Http\Controllers;

use App\Contabilidad\CierreMensual;
use App\Models\Auditoria;
use App\Models\Registro;
use App\Registros\AccesoRecursos;
use App\Registros\Adjuntos;
use App\Registros\ConsultaRegistros;
use App\Registros\ExportadorExcel;
use App\Registros\ReglasRegistro;
use App\Registros\SociosEmpresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Alta, consulta, edición y baja de los registros de la Matriz Maestra. El resto de tareas está en sus propias clases. */
class RegistroController extends Controller
{
    public function __construct(
        private readonly AccesoRecursos $acceso,
        private readonly ConsultaRegistros $consulta,
        private readonly ReglasRegistro $reglas,
        private readonly SociosEmpresa $socios,
        private readonly Adjuntos $adjuntos,
        private readonly ExportadorExcel $excel,
    ) {}

    public function index(Request $r, string $recurso): JsonResponse
    {
        $def = $this->acceso->recurso($r->user(), $recurso, 'ver');

        return response()->json($this->consulta->construir($r, $def, $recurso)->paginate(min((int) $r->query('por_pagina', 15), 200)));
    }

    public function exportar(Request $r, string $recurso)
    {
        $def = $this->acceso->recurso($r->user(), $recurso, 'exportar');

        return $this->excel->descargar($def, $recurso, $this->consulta->construir($r, $def, $recurso), $r->user());
    }

    public function show(Request $r, string $recurso, int $id): JsonResponse
    {
        $def = $this->acceso->recurso($r->user(), $recurso, 'ver');

        return response()->json($this->acceso->buscar($r->user(), $def, $recurso, $id));
    }

    public function store(Request $r, string $recurso): JsonResponse
    {
        $def = $this->acceso->recurso($r->user(), $recurso, 'crear');
        $datos = $r->validate($this->reglas->para($def, $recurso));
        $this->acceso->exigirAlcance($r->user(), $datos);
        $socios = $this->socios->validar($r, $recurso);

        $periodo = CierreMensual::periodoDe($recurso, $datos);
        abort_if($periodo && CierreMensual::estaCerrado((int) $datos['empresa_id'], $periodo), 409, 'Ese mes está cerrado contablemente. Pida a Gerencia que lo reabra para agregar registros.');
        $reg = new $def['modelo']($datos);
        $reg->creado_por = $r->user()->id;
        DB::transaction(function () use ($reg, $socios, $r) {
            $reg->save();
            $socios !== null && $this->socios->sincronizar($reg, $socios, $r->user()->id, $this->adjuntos);
        });
        Auditoria::registrar('crear', $recurso, $reg->id);

        return response()->json($reg->fresh(), 201);
    }

    public function update(Request $r, string $recurso, int $id): JsonResponse
    {
        $def = $this->acceso->recurso($r->user(), $recurso, 'editar');
        /** @var Registro $reg */
        $reg = $this->acceso->buscar($r->user(), $def, $recurso, $id);
        abort_if($reg->estaBloqueado(), 409, 'Un registro en revisión, aprobado o validado no se edita. Pida que lo reabran u observen.');

        $nuevos = $r->validate($this->reglas->para($def, $recurso, $id, true));
        $this->acceso->exigirAlcance($r->user(), $nuevos);
        $socios = $this->socios->validar($r, $recurso, $id);
        $marcasAntes = $reg::$virtuales ? $reg->marcas : null;
        $reg->fill($nuevos);
        $cambios = collect($reg->getDirty())->map(fn ($nuevo, $k) => ['antes' => $reg->getOriginal($k), 'despues' => $nuevo])->all();
        DB::transaction(function () use ($reg, $socios, $r) {
            $reg->save();
            $socios !== null && $this->socios->sincronizar($reg, $socios, $r->user()->id, $this->adjuntos);
        });
        if (array_key_exists('marcas', $nuevos) && $marcasAntes !== $reg->fresh()->marcas) {
            $cambios['marcas'] = ['antes' => $marcasAntes, 'despues' => $reg->fresh()->marcas];
        }
        Auditoria::registrar('editar', $recurso, $id, $cambios);

        return response()->json($reg->fresh());
    }

    public function destroy(Request $r, string $recurso, int $id): JsonResponse
    {
        $def = $this->acceso->recurso($r->user(), $recurso, 'eliminar');
        $reg = $this->acceso->buscar($r->user(), $def, $recurso, $id);
        abort_if($reg->estaBloqueado(), 409, 'Un registro en revisión, aprobado o validado no se elimina.');
        $this->adjuntos->borrar($reg);
        $reg->delete();
        Auditoria::registrar('eliminar', $recurso, $id, $reg->only(array_keys($def['reglas'])));

        return response()->json(['message' => 'Eliminado']);
    }
}

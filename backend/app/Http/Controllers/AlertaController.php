<?php

namespace App\Http\Controllers;

use App\Models\Alerta;
use App\Models\Auditoria;
use App\Models\User;
use App\Registros\AccesoRecursos;
use App\Registros\Alcance;
use App\Registros\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Alertas y planes de acción: se asignan (responsable + fecha límite), se regularizan con evidencia y las valida Gerencia. */
class AlertaController extends Controller
{
    public function __construct(private readonly AccesoRecursos $acceso) {}

    public function index(Request $r): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'alertas', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');
        $q = Alcance::aplicar(Alerta::query(), 'alertas', $r->user())->with(['responsable', 'creador', 'validador']);
        foreach (['estado', 'tipo', 'area', 'prioridad', 'empresa_id', 'responsable_id', 'ntv'] as $f) {
            $r->filled($f) && $q->where($f, $r->input($f));
        }
        $r->boolean('mias') && $q->where('responsable_id', $r->user()->id);
        $r->boolean('vencidas') && $q->where('estado', '!=', 'Cerrada')->whereDate('fecha_limite', '<', now()->toDateString());
        $cuenta = fn (?callable $f = null) => (clone $q)->when($f, fn ($x) => $f($x))->count();
        $resumen = [
            'abiertas' => $cuenta(fn ($x) => $x->where('estado', 'Abierta')), 'con_evidencia' => $cuenta(fn ($x) => $x->where('estado', 'Con evidencia')),
            'cerradas' => $cuenta(fn ($x) => $x->where('estado', 'Cerrada')),
            'vencidas' => $cuenta(fn ($x) => $x->where('estado', '!=', 'Cerrada')->whereDate('fecha_limite', '<', now()->toDateString())),
            'mias' => $cuenta(fn ($x) => $x->where('responsable_id', $r->user()->id)->where('estado', '!=', 'Cerrada')),
        ];
        $q->orderByRaw("case estado when 'Cerrada' then 1 else 0 end")->orderBy('fecha_limite')->orderByDesc('id');

        return response()->json(['resumen' => $resumen] + $q->paginate(min((int) $r->query('por_pagina', 15), 200))->toArray());
    }

    /** Personas a quienes se puede asignar una alerta: solo nombre, sin datos de acceso. */
    public function responsables(Request $r): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), 'alertas', 'ver'), 403, 'Su perfil no tiene permiso para esta acción');

        return response()->json(User::orderBy('name')->get(['id', 'name']));
    }

    private function buscar(Request $r, int $id, string $accion): Alerta
    {
        $def = $this->acceso->recurso($r->user(), 'alertas', $accion);

        return $this->acceso->buscar($r->user(), $def, 'alertas', $id);
    }

    private function salida(Alerta $a): JsonResponse
    {
        return response()->json($a->fresh(['responsable', 'creador', 'validador']));
    }

    public function store(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), 'alertas', 'crear');
        $d = $r->validate([
            'titulo' => ['required', 'string', 'max:200'], 'descripcion' => ['nullable', 'string', 'max:2000'],
            'empresa_id' => ['nullable', 'integer', 'exists:empresas,id'], 'ntv' => ['nullable', 'string', 'max:40'],
            'importe' => ['nullable', 'numeric'], 'prioridad' => ['required', 'in:Alta,Media,Baja'],
            'responsable_id' => ['nullable', 'integer', 'exists:users,id'], 'fecha_limite' => ['nullable', 'date'],
        ]);
        $this->acceso->exigirAlcance($r->user(), $d);
        $a = new Alerta;
        $a->fill($d + ['tipo' => 'MAN']);
        $a->forceFill(['tipo' => 'MAN', 'estado' => 'Abierta', 'creado_por' => $r->user()->id])->save();
        Auditoria::registrar('crear', 'alertas', $a->id);

        return $this->salida($a)->setStatusCode(201);
    }

    public function asignar(Request $r, int $id): JsonResponse
    {
        $a = $this->buscar($r, $id, 'editar');
        abort_if($a->estado === 'Cerrada', 409, 'La alerta ya está cerrada');
        $d = $r->validate([
            'responsable_id' => ['nullable', 'integer', 'exists:users,id'], 'fecha_limite' => ['nullable', 'date'], 'prioridad' => ['nullable', 'in:Alta,Media,Baja'],
        ]);
        $a->fill(array_filter($d, fn ($v) => $v !== null))->save();
        Auditoria::registrar('asignar', 'alertas', $id, $d);

        return $this->salida($a);
    }

    /** El responsable declara la alerta regularizada, con referencia (y archivo, por el endpoint de sustento). */
    public function regularizar(Request $r, int $id): JsonResponse
    {
        $a = $this->buscar($r, $id, 'editar');
        abort_unless($a->estado === 'Abierta', 409, 'Solo se regulariza una alerta Abierta');
        $d = $r->validate(['referencia_evidencia' => ['required', 'string', 'min:5', 'max:255']]);
        abort_if(! $a->tiene_archivo && ! $r->boolean('sin_archivo'), 422, 'Adjunte el archivo de evidencia o indique que solo hay referencia');
        $a->forceFill(['estado' => 'Con evidencia', 'referencia_evidencia' => $d['referencia_evidencia'], 'motivo_rechazo' => null])->save();
        Auditoria::registrar('regularizar', 'alertas', $id, $d);

        return $this->salida($a);
    }

    public function validar(Request $r, int $id): JsonResponse
    {
        $a = $this->buscar($r, $id, 'validar');
        abort_unless($a->estado === 'Con evidencia', 409, 'Solo se valida una alerta con evidencia');
        $a->forceFill(['estado' => 'Cerrada', 'validado_por' => $r->user()->id])->save();
        Auditoria::registrar('validar', 'alertas', $id);

        return $this->salida($a);
    }

    public function rechazar(Request $r, int $id): JsonResponse
    {
        $a = $this->buscar($r, $id, 'validar');
        abort_unless($a->estado === 'Con evidencia', 409, 'Solo se rechaza una alerta con evidencia');
        $d = $r->validate(['motivo' => ['required', 'string', 'min:10', 'max:500']]);
        $a->forceFill(['estado' => 'Abierta', 'motivo_rechazo' => $d['motivo']])->save();
        Auditoria::registrar('rechazar', 'alertas', $id, $d);

        return $this->salida($a);
    }
}

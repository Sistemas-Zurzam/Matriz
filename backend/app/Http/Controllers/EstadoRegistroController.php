<?php

namespace App\Http\Controllers;

use App\Alertas\Alertas;
use App\Models\Auditoria;
use App\Registros\AccesoRecursos;
use App\Registros\Recursos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Flujo común: Registrado → En revisión → (Observado ↔ En revisión) → Aprobado → Validado → Cerrado.
 * Quien registra no revisa, aprueba ni valida lo suyo. Observar exige un comentario y abre una alerta con responsable y fecha límite.
 */
class EstadoRegistroController extends Controller
{
    public function __construct(private readonly AccesoRecursos $acceso) {}

    private function cargar(Request $r, string $recurso, int $id, string $accion): array
    {
        abort_if(Recursos::sinValidacion($recurso), 404, 'Este registro no pasa por el flujo de estados');
        $def = $this->acceso->recurso($r->user(), $recurso, $accion);

        return [$def, $this->acceso->buscar($r->user(), $def, $recurso, $id)];
    }

    private function pasar($reg, string $recurso, int $id, string $a, array $det = [], ?int $validador = null)
    {
        $reg->forceFill(['estado' => $a] + ($validador !== null ? ['validado_por' => $validador] : []))->save();
        Auditoria::registrar('estado', $recurso, $id, ['estado' => $a] + $det);

        return response()->json($reg->fresh(['creador', 'validador']));
    }

    private function clave(string $recurso, int $id): string
    {
        return "$recurso:$id";
    }

    public function enviar(Request $r, string $recurso, int $id): JsonResponse
    {
        [, $reg] = $this->cargar($r, $recurso, $id, 'escribir');
        abort_unless(in_array($reg->estado, ['Registrado', 'Observado'], true), 409, 'Solo se envía a revisión un registro Registrado u Observado');
        $subsana = $reg->estado === 'Observado';
        $res = $this->pasar($reg, $recurso, $id, 'En revisión', $subsana ? ['subsanado' => true] : []);
        $subsana && Alertas::marcarRegularizada('OBS', $this->clave($recurso, $id), 'Corregido y reenviado a revisión por '.$r->user()->name);

        return $res;
    }

    public function observar(Request $r, string $recurso, int $id): JsonResponse
    {
        [, $reg] = $this->cargar($r, $recurso, $id, 'aprobar');
        $d = $r->validate([
            'comentario' => ['required', 'string', 'min:10', 'max:1000'],
            'responsable_id' => ['nullable', 'integer', 'exists:users,id'], 'fecha_limite' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        abort_unless(in_array($reg->estado, ['En revisión', 'Aprobado'], true), 409, 'Solo se observa un registro En revisión o Aprobado');
        abort_if($reg->creado_por === $r->user()->id, 403, 'No puede observar un registro que usted mismo registró');
        $alerta = Alertas::abrir('OBS', $this->clave($recurso, $id), [
            'empresa_id' => $reg->empresa_id ?? null, 'titulo' => 'Registro observado: '.Recursos::TITULOS[$recurso].' #'.$id,
            'descripcion' => $d['comentario'], 'origen_recurso' => $recurso, 'origen_id' => $id, 'prioridad' => 'Media',
            'responsable_id' => $d['responsable_id'] ?? $reg->creado_por, 'fecha_limite' => $d['fecha_limite'] ?? now()->addDays(3)->toDateString(),
            'creado_por' => $r->user()->id,
        ]);

        return $this->pasar($reg, $recurso, $id, 'Observado', ['comentario' => $d['comentario'], 'alerta' => $alerta->id]);
    }

    public function aprobar(Request $r, string $recurso, int $id): JsonResponse
    {
        [, $reg] = $this->cargar($r, $recurso, $id, 'aprobar');
        abort_unless($reg->estado === 'En revisión', 409, 'Solo se aprueba un registro En revisión');
        abort_if($reg->creado_por === $r->user()->id, 403, 'No puede aprobar un registro que usted mismo registró');
        Alertas::cerrarDe('OBS', $this->clave($recurso, $id), $r->user()->id);

        return $this->pasar($reg, $recurso, $id, 'Aprobado');
    }

    public function cerrar(Request $r, string $recurso, int $id): JsonResponse
    {
        [, $reg] = $this->cargar($r, $recurso, $id, 'validar');
        abort_unless($reg->estado === 'Validado', 409, 'Solo se cierra un registro Validado');

        return $this->pasar($reg, $recurso, $id, 'Cerrado');
    }
}

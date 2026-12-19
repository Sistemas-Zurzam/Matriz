<?php

namespace App\Http\Controllers;

use App\Importacion\LectorCronograma;
use App\Models\Auditoria;
use App\Models\CuotaDeuda;
use App\Models\Deuda;
use App\Registros\AccesoRecursos;
use App\Tesoreria\CronogramaDeuda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cronograma de cuotas de un préstamo y registro de sus pagos. Cada cambio recalcula el préstamo
 * (capital pendiente, cuotas que faltan, próximo vencimiento y estado) y queda en la bitácora.
 */
class CronogramaDeudaController extends Controller
{
    private const R = 'deudas';

    public function __construct(private readonly AccesoRecursos $acceso, private readonly CronogramaDeuda $calculo) {}

    private function deuda(Request $r, int $id, string $accion, bool $editable = false): Deuda
    {
        $def = $this->acceso->recurso($r->user(), self::R, $accion);
        $d = $this->acceso->buscar($r->user(), $def, self::R, $id);
        abort_if($editable && $d->estaBloqueado(), 422, 'El préstamo ya está en revisión o validado: pida reabrirlo para cambiar su cronograma.');

        return $d;
    }

    private function cuota(Request $r, int $id): CuotaDeuda
    {
        $c = CuotaDeuda::findOrFail($id);
        $this->deuda($r, $c->deuda_id, 'editar', true);

        return $c;
    }

    /** @return array<string, mixed> */
    private function respuesta(Deuda $d): array
    {
        $d = $d->fresh();
        $cuotas = $d->cuotas()->with('pagador')->get();
        $hoy = now()->toDateString();
        $pagadas = $cuotas->where('monto_pagado', '>', 0);

        return [
            'deuda' => $d->only(['id', 'empresa_id', 'acreedor', 'tipo', 'moneda', 'monto_original', 'capital_pendiente', 'cuota', 'tasa', 'proximo_vencimiento', 'cuotas_pendientes', 'estado_deuda', 'estado']),
            'bloqueado' => $d->estaBloqueado(),
            'cuotas' => $cuotas->map(fn ($c) => $c->toArray() + ['vencida' => $c->estado !== 'Pagada' && $c->fecha_vencimiento->toDateString() < $hoy, 'pagado_por_nombre' => $c->pagador?->name])->values(),
            'resumen' => [
                'cuotas' => $cuotas->count(), 'pagadas' => $cuotas->where('estado', 'Pagada')->count(), 'vencidas' => $cuotas->filter(fn ($c) => $c->estado !== 'Pagada' && $c->fecha_vencimiento->toDateString() < $hoy)->count(),
                'total_pagado' => round((float) $pagadas->sum(fn ($c) => (float) $c->monto_pagado), 2),
                'por_pagar' => round((float) $cuotas->sum(fn ($c) => (float) $c->saldo), 2),
                'intereses_por_pagar' => round((float) $cuotas->where('estado', '!=', 'Pagada')->sum(fn ($c) => (float) $c->interes), 2),
            ],
        ];
    }

    public function mostrar(Request $r, int $id): JsonResponse
    {
        return response()->json($this->respuesta($this->deuda($r, $id, 'ver')));
    }

    public function generar(Request $r, int $id): JsonResponse
    {
        $d = $this->deuda($r, $id, 'editar', true);
        $f = $r->validate([
            'capital' => ['required', 'numeric', 'gt:0'], 'cuotas' => ['required', 'integer', 'between:1,360'], 'primera_fecha' => ['required', 'date'],
            'tasa' => ['nullable', 'numeric', 'min:0', 'max:500'], 'otros' => ['nullable', 'numeric', 'min:0'], 'con_interes' => ['nullable', 'boolean'],
        ]);
        abort_if($d->cuotas()->where('monto_pagado', '>', 0)->exists(), 422, 'El cronograma ya tiene pagos registrados: revierta esos pagos antes de volver a generarlo.');
        $filas = $this->calculo->generar((float) $f['capital'], (int) $f['cuotas'], $f['primera_fecha'], isset($f['tasa']) ? (float) $f['tasa'] : null, (float) ($f['otros'] ?? 0), (bool) ($f['con_interes'] ?? true));
        $this->reemplazar($d, $filas);
        Auditoria::registrar('cronograma_generado', self::R, $d->id, ['cuotas' => count($filas), 'capital' => $f['capital']]);

        return response()->json($this->respuesta($d), 201);
    }

    /** @param list<array<string, mixed>> $filas */
    private function reemplazar(Deuda $d, array $filas): void
    {
        DB::transaction(function () use ($d, $filas) {
            $d->cuotas()->delete();
            foreach ($filas as $fila) {
                $d->cuotas()->forceCreate($fila + ['empresa_id' => $d->empresa_id, 'deuda_id' => $d->id]);
            }
            $d->sincronizarConCronograma();
        });
    }

    /**
     * Carga el cronograma que entrega el banco (Excel o CSV). Sin «confirmar» solo lo revisa y muestra qué se cargaría;
     * con «confirmar» lo guarda, siempre que no tenga errores.
     */
    public function importar(Request $r, int $id, LectorCronograma $lector): JsonResponse
    {
        $d = $this->deuda($r, $id, 'editar', true);
        $r->validate(['archivo' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'], 'confirmar' => ['nullable', 'boolean']]);
        abort_if($d->cuotas()->where('monto_pagado', '>', 0)->exists(), 422, 'El cronograma ya tiene pagos registrados: revierta esos pagos antes de reemplazarlo.');
        try {
            $res = $lector->leer($r->file('archivo')->getRealPath());
        } catch (\Throwable) {
            abort(422, 'No se pudo leer el archivo. Use el Excel (.xlsx) o CSV del banco, sin protección.');
        }
        $capital = round(array_sum(array_column($res['filas'], 'capital')), 2);
        if ($res['filas'] && $d->capital_pendiente !== null && abs($capital - (float) $d->capital_pendiente) > 1) {
            $res['avisos'][] = 'El capital del cronograma (S/ '.number_format($capital, 2).') no coincide con el capital pendiente del préstamo (S/ '.number_format((float) $d->capital_pendiente, 2).'). Al guardar, el préstamo tomará el del cronograma.';
        }
        $guardado = false;
        if ($r->boolean('confirmar') && ! $res['errores'] && $res['filas']) {
            $this->reemplazar($d, $res['filas']);
            Auditoria::registrar('cronograma_importado', self::R, $d->id, ['archivo' => $r->file('archivo')->getClientOriginalName(), 'cuotas' => count($res['filas']), 'capital' => $capital]);
            $guardado = true;
        }

        return response()->json($res + ['guardado' => $guardado, 'total_capital' => $capital, 'total_intereses' => round(array_sum(array_column($res['filas'], 'interes')), 2)]);
    }

    /** Corrige una cuota con los datos reales del banco (fecha, capital, interés, seguros). No se edita una cuota ya pagada. */
    public function editar(Request $r, int $id): JsonResponse
    {
        $c = $this->cuota($r, $id);
        abort_if($c->monto_pagado > 0, 422, 'La cuota tiene pagos: revierta el pago para corregirla.');
        $c->update($r->validate(['fecha_vencimiento' => ['sometimes', 'date'], 'capital' => ['sometimes', 'numeric', 'min:0'], 'interes' => ['sometimes', 'numeric', 'min:0'], 'otros' => ['sometimes', 'numeric', 'min:0']]));
        $c->deuda->sincronizarConCronograma();
        Auditoria::registrar('cuota_editada', self::R, $c->deuda_id, ['cuota' => $c->numero]);

        return response()->json($this->respuesta($c->deuda));
    }

    /** Registra un pago (completo o parcial). Los pagos de una misma cuota se acumulan. */
    public function pagar(Request $r, int $id): JsonResponse
    {
        $c = $this->cuota($r, $id);
        abort_if($c->estado === 'Pagada', 422, 'La cuota ya está pagada.');
        $f = $r->validate(['fecha_pago' => ['required', 'date', 'before_or_equal:today'], 'monto' => ['nullable', 'numeric', 'gt:0'], 'referencia' => ['nullable', 'string', 'max:120']]);
        $monto = (float) ($f['monto'] ?? $c->saldo);
        abort_if($monto > (float) $c->saldo + 0.005, 422, 'El pago es mayor que lo que falta de la cuota (S/ '.$c->saldo.').');
        $acumulado = round((float) $c->monto_pagado + $monto, 2);
        $c->forceFill(['monto_pagado' => $acumulado, 'estado' => $acumulado >= (float) $c->total - 0.005 ? 'Pagada' : 'Parcial', 'fecha_pago' => $f['fecha_pago'],
            'referencia_pago' => $f['referencia'] ?? $c->referencia_pago, 'pagado_por' => $r->user()->id])->save();
        $c->deuda->sincronizarConCronograma();
        Auditoria::registrar('cuota_pagada', self::R, $c->deuda_id, ['cuota' => $c->numero, 'monto' => $monto, 'estado' => $c->estado, 'referencia' => $f['referencia'] ?? null]);

        return response()->json($this->respuesta($c->deuda));
    }

    /** Deshace los pagos de una cuota (por ejemplo, si se registró por error). */
    public function revertir(Request $r, int $id): JsonResponse
    {
        $c = $this->cuota($r, $id);
        abort_if($c->monto_pagado <= 0, 422, 'La cuota no tiene pagos.');
        $r->validate(['motivo' => ['required', 'string', 'min:10', 'max:500']]);
        $antes = ['monto' => $c->monto_pagado, 'fecha' => $c->fecha_pago?->toDateString(), 'referencia' => $c->referencia_pago];
        $c->forceFill(['monto_pagado' => 0, 'estado' => 'Pendiente', 'fecha_pago' => null, 'referencia_pago' => null, 'pagado_por' => null])->save();
        $c->deuda->sincronizarConCronograma();
        Auditoria::registrar('cuota_pago_revertido', self::R, $c->deuda_id, ['cuota' => $c->numero, 'motivo' => $r->input('motivo')] + $antes);

        return response()->json($this->respuesta($c->deuda));
    }

    public function eliminar(Request $r, int $id): JsonResponse
    {
        $d = $this->deuda($r, $id, 'editar', true);
        abort_if($d->cuotas()->where('monto_pagado', '>', 0)->exists(), 422, 'Hay cuotas con pagos: revierta esos pagos antes de borrar el cronograma.');
        $n = $d->cuotas()->delete();
        Auditoria::registrar('cronograma_eliminado', self::R, $d->id, ['cuotas' => $n]);

        return response()->json($this->respuesta($d));
    }
}

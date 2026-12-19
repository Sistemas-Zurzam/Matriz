<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Banco;
use App\Models\CobroPago;
use App\Models\PagoProgramado;
use App\Registros\AccesoRecursos;
use App\Registros\Alcance;
use App\Registros\Permisos;
use App\Tesoreria\AjustesTesoreria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Programación de pagos con control dual: Tesorería propone, otra persona aprueba y, desde el umbral de prioridad alta,
 * una segunda persona distinta aprueba de nuevo. Quien propone no aprueba y nadie aprueba dos veces el mismo pago.
 */
class PagosProgramadosController extends Controller
{
    private const R = 'pagos-programados';

    public function __construct(private readonly AccesoRecursos $acceso, private readonly AjustesTesoreria $ajustes) {}

    private function pago(Request $r, int $id, string $accion): PagoProgramado
    {
        $def = $this->acceso->recurso($r->user(), self::R, $accion);

        return $this->acceso->buscar($r->user(), $def, self::R, $id);
    }

    private function cambiar(PagoProgramado $p, string $estado, array $extra, string $accion, array $det = []): JsonResponse
    {
        $p->forceFill(['estado' => $estado] + $extra)->save();
        Auditoria::registrar($accion, self::R, $p->id, ['estado' => $estado] + $det);

        return response()->json($this->fila($p->fresh(['creador', 'primeraAprobacion', 'segundaAprobacion', 'empresa:id,razon_social'])));
    }

    /** @return array<string, mixed> */
    private function fila(PagoProgramado $p): array
    {
        return $p->toArray() + ['requiere_doble' => (float) $p->importe >= $this->ajustes->todos()['umbral_alta'] && $p->moneda === 'PEN'];
    }

    public function index(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'ver');
        $f = $r->validate(['empresa_id' => ['nullable', 'integer'], 'estado' => ['nullable', 'in:'.implode(',', PagoProgramado::ESTADOS_PAGO)], 'desde' => ['nullable', 'date'], 'hasta' => ['nullable', 'date']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');
        $q = Alcance::aplicar(PagoProgramado::query()->with(['creador', 'primeraAprobacion', 'segundaAprobacion', 'empresa:id,razon_social']), self::R, $r->user())
            ->when($f['empresa_id'] ?? null, fn ($x, $v) => $x->where('empresa_id', $v))->when($f['estado'] ?? null, fn ($x, $v) => $x->where('estado', $v))
            ->when($f['desde'] ?? null, fn ($x, $v) => $x->where('fecha_programada', '>=', $v))->when($f['hasta'] ?? null, fn ($x, $v) => $x->where('fecha_programada', '<=', $v));
        // Los totales se calculan en la base sobre todo el filtro; solo las filas de la página se traen completas.
        $totales = (clone $q)->toBase()->where('moneda', 'PEN')->selectRaw('estado, sum(importe) as total')->groupBy('estado')->pluck('total', 'estado');
        $pagina = $q->orderBy('fecha_programada')->orderByDesc('importe')->paginate(min((int) $r->query('por_pagina', 15), 200));
        $suma = fn (string $e) => round((float) ($totales[$e] ?? 0), 2);
        $liquidez = $this->liquidez($r, $f['empresa_id'] ?? null);
        $autorizado = $suma('Autorizado');

        return response()->json([
            'umbral_doble' => $this->ajustes->todos()['umbral_alta'],
            'resumen' => ['por_aprobar' => round($suma('Propuesto') + $suma('Primera aprobación'), 2), 'autorizado' => $autorizado, 'pagado' => $suma('Pagado'),
                'caja_disponible' => $liquidez, 'cubre_autorizado' => $liquidez === null ? null : $liquidez >= $autorizado],
            'pagos' => $pagina->getCollection()->map(fn ($p) => $this->fila($p))->values(),
            'pagina' => ['actual' => $pagina->currentPage(), 'ultima' => $pagina->lastPage(), 'total' => $pagina->total(), 'desde' => $pagina->firstItem(), 'hasta' => $pagina->lastItem()],
        ]);
    }

    /** Disponible del último corte de Bancos y caja (la misma liquidez que el resumen). Null si no hay corte o no se puede ver. */
    private function liquidez(Request $r, ?int $empresa): ?float
    {
        if (! Permisos::puede($r->user(), 'bancos', 'ver')) {
            return null;
        }
        $q = fn () => Alcance::aplicar(Banco::query(), 'bancos', $r->user())->when($empresa, fn ($x) => $x->where('empresa_id', $empresa));
        $corte = $q()->max('fecha_corte');

        return $corte ? round((float) $q()->where('fecha_corte', $corte)->get()->filter(fn ($b) => $b->disponible !== null)->sum(fn ($b) => (float) $b->disponible), 2) : null;
    }

    /** Cuentas por pagar próximas a vencer que aún no se programaron. */
    public function sugeridos(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'crear');
        abort_unless(Permisos::puede($r->user(), 'cobros-pagos', 'ver'), 403, 'Su perfil no tiene permiso para ver las cuentas por pagar');
        $ya = PagoProgramado::whereNotNull('cobro_pago_id')->where('estado', '!=', 'Rechazado')->pluck('cobro_pago_id');
        $filas = Alcance::aplicar(CobroPago::query(), 'cobros-pagos', $r->user())->where('tipo', 'Pagar')->where('saldo', '>', 0)->whereNotNull('fecha_vencimiento')
            ->where('fecha_vencimiento', '<=', now()->addDays(14)->toDateString())->whereNotIn('id', $ya)->with('empresa:id,razon_social')->orderBy('fecha_vencimiento')->limit(100)->get();

        return response()->json($filas->map(fn ($x) => ['id' => $x->id, 'empresa_id' => $x->empresa_id, 'empresa' => $x->empresa?->razon_social, 'beneficiario' => $x->contraparte,
            'concepto' => $x->documento, 'importe' => (float) $x->saldo, 'fecha_vencimiento' => substr((string) $x->fecha_vencimiento, 0, 10)])->values());
    }

    public function aprobar(Request $r, int $id): JsonResponse
    {
        $p = $this->pago($r, $id, 'aprobar');
        $u = $r->user();
        abort_unless(in_array($p->estado, ['Propuesto', 'Primera aprobación'], true), 409, 'Solo se aprueba un pago Propuesto o con primera aprobación');
        abort_if($p->creado_por === $u->id, 403, 'No puede aprobar un pago que usted mismo propuso');
        $doble = (float) $p->importe >= $this->ajustes->todos()['umbral_alta'] && $p->moneda === 'PEN';
        if ($p->estado === 'Primera aprobación') {
            abort_if($p->aprobado_1_por === $u->id, 403, 'La segunda aprobación debe ser de otra persona');

            return $this->cambiar($p, 'Autorizado', ['aprobado_2_por' => $u->id, 'aprobado_2_en' => now()], 'aprobar', ['aprobacion' => 2]);
        }
        if ($doble) {
            return $this->cambiar($p, 'Primera aprobación', ['aprobado_1_por' => $u->id, 'aprobado_1_en' => now()], 'aprobar', ['aprobacion' => 1]);
        }

        return $this->cambiar($p, 'Autorizado', ['aprobado_1_por' => $u->id, 'aprobado_1_en' => now()], 'aprobar', ['aprobacion' => 1]);
    }

    public function rechazar(Request $r, int $id): JsonResponse
    {
        $p = $this->pago($r, $id, 'aprobar');
        $d = $r->validate(['motivo' => ['required', 'string', 'min:10', 'max:1000']]);
        abort_unless(in_array($p->estado, ['Propuesto', 'Primera aprobación'], true), 409, 'Solo se rechaza un pago Propuesto o con primera aprobación');
        abort_if($p->creado_por === $r->user()->id, 403, 'No puede rechazar un pago que usted mismo propuso; elimínelo');

        return $this->cambiar($p, 'Rechazado', ['motivo_rechazo' => $d['motivo']], 'rechazar', ['motivo' => $d['motivo']]);
    }

    /** Tesorería registra que el pago autorizado se ejecutó, con su constancia. */
    public function pagar(Request $r, int $id): JsonResponse
    {
        $p = $this->pago($r, $id, 'editar');
        $d = $r->validate(['referencia' => ['required', 'string', 'max:120'], 'fecha' => ['nullable', 'date']]);
        abort_unless($p->estado === 'Autorizado', 409, 'Solo se paga un pago Autorizado');

        return $this->cambiar($p, 'Pagado', ['pagado_en' => $d['fecha'] ?? now()->toDateString(), 'referencia_pago' => $d['referencia']], 'pagar', ['referencia' => $d['referencia']]);
    }
}

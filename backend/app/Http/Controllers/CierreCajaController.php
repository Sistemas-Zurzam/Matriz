<?php

namespace App\Http\Controllers;

use App\Alertas\Alertas;
use App\Models\Auditoria;
use App\Models\Cuenta;
use App\Models\SaldoDiario;
use App\Registros\AccesoRecursos;
use App\Registros\Alcance;
use App\Registros\Permisos;
use App\Tesoreria\CierreDeCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Cierre de caja diario: consulta del día, carga de saldos por lote y validación del cierre completo. */
class CierreCajaController extends Controller
{
    private const R = 'saldos-diarios';

    public function __construct(private readonly AccesoRecursos $acceso, private readonly CierreDeCaja $cierre) {}

    public function show(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'ver');
        $d = $r->validate(['fecha' => ['nullable', 'date_format:Y-m-d'], 'empresa_id' => ['nullable', 'integer', 'exists:empresas,id']]);
        $this->exigirEmpresa($r, $d['empresa_id'] ?? null);

        return response()->json($this->cierre->resumen($r->user(), $d['empresa_id'] ?? null, $d['fecha'] ?? null));
    }

    /** Guarda de una vez los saldos de varias cuentas de un día. Un saldo vacío no se guarda (no se asume cero). */
    public function guardar(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'escribir');
        $d = $r->validate([
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'saldos' => ['required', 'array', 'min:1', 'max:200'],
            'saldos.*.cuenta_id' => ['required', 'integer', 'exists:cuentas,id'],
            'saldos.*.saldo' => ['nullable', 'numeric', 'between:-999999999999,999999999999'],
        ]);
        $u = $r->user();
        $cuentas = Alcance::aplicar(Cuenta::query(), 'cuentas', $u)->whereIn('id', collect($d['saldos'])->pluck('cuenta_id'))->get()->keyBy('id');
        $creados = $actualizados = 0;
        $omitidos = [];
        DB::transaction(function () use ($d, $u, $cuentas, &$creados, &$actualizados, &$omitidos) {
            foreach ($d['saldos'] as $x) {
                $c = $cuentas->get($x['cuenta_id']);
                if (! $c) {
                    abort(403, 'No puede registrar saldos de una cuenta que no tiene asignada');
                }
                if (! isset($x['saldo']) || $x['saldo'] === '') {
                    continue;
                }
                $s = SaldoDiario::where('cuenta_id', $c->id)->whereDate('fecha', $d['fecha'])->first();
                if ($s?->estaBloqueado()) {
                    $omitidos[] = ['cuenta' => $c->nombre, 'motivo' => $s->esValidado() ? 'ya está validado' : 'está '.mb_strtolower($s->estado)];

                    continue;
                }
                if ($s) {
                    abort_unless(Permisos::puede($u, self::R, 'editar'), 403, 'Su perfil no puede corregir saldos ya registrados');
                    if ((float) $s->saldo_cierre !== (float) $x['saldo']) {
                        Auditoria::registrar('editar', self::R, $s->id, ['saldo_cierre' => ['antes' => $s->saldo_cierre, 'despues' => $x['saldo']]]);
                    }
                    $s->forceFill(['saldo_cierre' => $x['saldo']])->save();
                    $actualizados++;
                } else {
                    abort_unless(Permisos::puede($u, self::R, 'crear'), 403, 'Su perfil no puede registrar saldos nuevos');
                    $s = new SaldoDiario(['empresa_id' => $c->empresa_id, 'cuenta_id' => $c->id, 'fecha' => $d['fecha'], 'saldo_cierre' => $x['saldo']]);
                    $s->creado_por = $u->id;
                    $s->save();
                    Auditoria::registrar('crear', self::R, $s->id);
                    $creados++;
                }
            }
        });

        return response()->json(['creados' => $creados, 'actualizados' => $actualizados, 'omitidos' => $omitidos]);
    }

    /** Valida todos los saldos registrados del día (los que registró el mismo usuario se dejan para otra persona). */
    public function validar(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'validar');
        $d = $r->validate(['fecha' => ['required', 'date_format:Y-m-d'], 'empresa_id' => ['nullable', 'integer', 'exists:empresas,id']]);
        $this->exigirEmpresa($r, $d['empresa_id'] ?? null);
        $filas = $this->delDia($r, $d)->whereIn('estado', ['Registrado', 'En revisión', 'Aprobado'])->get();
        $validados = 0;
        $propios = 0;
        foreach ($filas as $s) {
            if ($s->creado_por === $r->user()->id) {
                $propios++;

                continue;
            }
            $s->forceFill(['estado' => 'Validado', 'validado_por' => $r->user()->id])->save();
            Auditoria::registrar('validar', self::R, $s->id);
            $validados++;
        }
        $validados && Alertas::cerrarDe('OBS', $this->clave($d), $r->user()->id);

        return response()->json(['validados' => $validados, 'propios_sin_validar' => $propios]);
    }

    public function reabrir(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'validar');
        $d = $r->validate(['fecha' => ['required', 'date_format:Y-m-d'], 'empresa_id' => ['nullable', 'integer', 'exists:empresas,id'], 'motivo' => ['required', 'string', 'min:10', 'max:500']]);
        $this->exigirEmpresa($r, $d['empresa_id'] ?? null);
        $n = 0;
        foreach ($this->delDia($r, $d)->where('estado', '!=', 'Registrado')->get() as $s) {
            $s->forceFill(['estado' => 'Registrado', 'validado_por' => null])->save();
            Auditoria::registrar('reabrir', self::R, $s->id, ['motivo' => $d['motivo']]);
            $n++;
        }

        return response()->json(['reabiertos' => $n]);
    }

    private function clave(array $d): string
    {
        return 'saldos-diarios:'.$d['fecha'].':'.($d['empresa_id'] ?? 'todas');
    }

    /** Quien registró los saldos los envía a revisión; no se envía un cierre con cuentas sin saldo (no se asume cero). */
    public function enviar(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'escribir');
        $d = $r->validate(['fecha' => ['required', 'date_format:Y-m-d'], 'empresa_id' => ['nullable', 'integer', 'exists:empresas,id']]);
        $this->exigirEmpresa($r, $d['empresa_id'] ?? null);
        $resumen = $this->cierre->resumen($r->user(), $d['empresa_id'] ?? null, $d['fecha']);
        abort_if($resumen['sin_saldo'] !== [], 422, 'Faltan saldos de: '.collect($resumen['sin_saldo'])->pluck('nombre')->implode(', ').'. Regístrelos (use 0 solo si está confirmado) antes de enviar a revisión.');
        $filas = $this->delDia($r, $d)->whereIn('estado', ['Registrado', 'Observado'])->get();
        abort_if($filas->isEmpty(), 409, 'No hay saldos por enviar a revisión en esa fecha');
        $subsana = $filas->contains('estado', 'Observado');
        foreach ($filas as $s) {
            $s->forceFill(['estado' => 'En revisión'])->save();
            Auditoria::registrar('estado', self::R, $s->id, ['estado' => 'En revisión']);
        }
        $subsana && Alertas::marcarRegularizada('OBS', $this->clave($d), 'Saldos corregidos y reenviados a revisión por '.$r->user()->name);

        return response()->json(['enviados' => $filas->count()]);
    }

    public function aprobar(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'aprobar');
        $d = $r->validate(['fecha' => ['required', 'date_format:Y-m-d'], 'empresa_id' => ['nullable', 'integer', 'exists:empresas,id']]);
        $this->exigirEmpresa($r, $d['empresa_id'] ?? null);
        $n = 0;
        foreach ($this->delDia($r, $d)->where('estado', 'En revisión')->where('creado_por', '!=', $r->user()->id)->get() as $s) {
            $s->forceFill(['estado' => 'Aprobado'])->save();
            Auditoria::registrar('estado', self::R, $s->id, ['estado' => 'Aprobado']);
            $n++;
        }
        abort_if($n === 0, 409, 'No hay saldos en revisión registrados por otra persona');
        Alertas::cerrarDe('OBS', $this->clave($d), $r->user()->id);

        return response()->json(['aprobados' => $n]);
    }

    /** Devuelve el cierre a quien lo registró con un comentario y abre una alerta con responsable y fecha límite. */
    public function observar(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'aprobar');
        $d = $r->validate(['fecha' => ['required', 'date_format:Y-m-d'], 'empresa_id' => ['nullable', 'integer', 'exists:empresas,id'], 'comentario' => ['required', 'string', 'min:10', 'max:1000']]);
        $this->exigirEmpresa($r, $d['empresa_id'] ?? null);
        $filas = $this->delDia($r, $d)->whereIn('estado', ['En revisión', 'Aprobado'])->where('creado_por', '!=', $r->user()->id)->get();
        abort_if($filas->isEmpty(), 409, 'No hay saldos en revisión registrados por otra persona');
        foreach ($filas as $s) {
            $s->forceFill(['estado' => 'Observado'])->save();
            Auditoria::registrar('estado', self::R, $s->id, ['estado' => 'Observado', 'comentario' => $d['comentario']]);
        }
        $alerta = Alertas::abrir('OBS', $this->clave($d), [
            'empresa_id' => $d['empresa_id'] ?? null, 'titulo' => 'Cierre de caja del '.$d['fecha'].' observado', 'descripcion' => $d['comentario'],
            'origen_recurso' => self::R, 'origen_id' => $filas->first()->id, 'responsable_id' => $filas->first()->creado_por,
            'fecha_limite' => now()->addDay()->toDateString(), 'area' => 'Tesorería', 'creado_por' => $r->user()->id,
        ]);

        return response()->json(['observados' => $filas->count(), 'alerta' => $alerta->id]);
    }

    private function delDia(Request $r, array $d)
    {
        return Alcance::aplicar(SaldoDiario::query(), self::R, $r->user())->whereDate('fecha', $d['fecha'])
            ->when($d['empresa_id'] ?? null, fn ($q, $e) => $q->where('empresa_id', $e));
    }

    private function exigirEmpresa(Request $r, ?int $empresa): void
    {
        abort_unless($empresa === null || Alcance::permiteEmpresas($r->user(), [$empresa]), 403, 'No tiene asignada esa empresa');
    }
}

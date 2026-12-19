<?php

namespace App\Http\Controllers;

use App\Alertas\Alertas;
use App\Models\Auditoria;
use App\Models\MovimientoBancario;
use App\Models\User;
use App\Registros\AccesoRecursos;
use App\Registros\Adjuntos;
use App\Registros\Alcance;
use App\Registros\Permisos;
use App\Tesoreria\AjustesTesoreria;
use App\Tesoreria\PagosObservados;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pagos observados: qué falta sustentar de los egresos del banco. Tesorería sustenta; otra persona da la conformidad. */
class PagosObservadosController extends Controller
{
    private const R = 'movimientos-bancarios';

    public function __construct(private readonly AccesoRecursos $acceso, private readonly Adjuntos $adjuntos, private readonly AjustesTesoreria $ajustes) {}

    private function pago(Request $r, int $id, string $accion): MovimientoBancario
    {
        $def = $this->acceso->recurso($r->user(), self::R, $accion);
        $m = $this->acceso->buscar($r->user(), $def, self::R, $id);
        abort_unless($m->importe < 0, 422, 'Solo los egresos tienen sustento de pago');

        return $m;
    }

    public function index(Request $r, PagosObservados $po): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'ver');
        $f = $r->validate(['empresa_id' => ['nullable', 'integer'], 'cuenta_id' => ['nullable', 'integer'], 'periodo' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'estado' => ['nullable', 'in:Pendiente,Sustentado,Conforme'], 'prioridad' => ['nullable', 'in:Alta,Media,Baja']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');

        return response()->json($po->listar($r->user(), $f));
    }

    /** Tesorería registra el beneficiario y el sustento y marca el pago como sustentado. */
    public function sustentar(Request $r, int $id): JsonResponse
    {
        $m = $this->pago($r, $id, 'editar');
        abort_if($m->sustento_estado === 'Conforme', 409, 'El sustento ya tiene conformidad. Pida a quien la dio que lo reabra.');
        $d = $r->validate(['beneficiario' => ['nullable', 'string', 'max:255'], 'sustento' => ['nullable', 'string', 'max:255'], 'observacion_pago' => ['nullable', 'string', 'max:2000']]);
        $m->fill(array_filter($d, fn ($v) => $v !== null));
        abort_if(trim((string) $m->beneficiario) === '', 422, 'Registre el beneficiario del pago.');
        abort_if(! $m->getRawOriginal('sustento_archivo') && trim((string) $m->sustento) === '', 422, 'Adjunte el archivo de sustento o indique la referencia del documento.');
        $m->forceFill(['sustento_estado' => 'Sustentado', 'sustentado_por' => $r->user()->id, 'sustentado_en' => now()])->save();
        Auditoria::registrar('sustentar', self::R, $id);

        return response()->json($m->fresh());
    }

    public function archivo(Request $r, int $id): JsonResponse
    {
        $m = $this->pago($r, $id, 'editar');
        abort_if($m->sustento_estado === 'Conforme', 409, 'El sustento ya tiene conformidad.');
        $r->validate(['archivo' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,xlsx,xls,docx,doc']], ['archivo.mimes' => 'Solo se permiten archivos PDF, imagen (JPG o PNG), Excel o Word.', 'archivo.max' => 'El archivo no debe pesar más de 10 MB.']);
        $nombre = $this->adjuntos->guardar($m, $r->file('archivo'), self::R);
        Auditoria::registrar('adjuntar', self::R, $id, ['archivo' => $nombre]);

        return response()->json($m->fresh());
    }

    /** Conformidad del sustento: la da una persona distinta de quien lo registró. */
    public function conforme(Request $r, int $id): JsonResponse
    {
        $m = $this->pago($r, $id, 'validar');
        abort_unless($m->sustento_estado === 'Sustentado', 409, 'El pago aún no está sustentado.');
        abort_if($m->sustentado_por === $r->user()->id, 403, 'No puede dar conformidad a un sustento que usted mismo registró');
        $m->forceFill(['sustento_estado' => 'Conforme', 'conforme_por' => $r->user()->id, 'conforme_en' => now()])->save();
        Auditoria::registrar('validar', self::R, $id, ['sustento' => 'conforme']);

        return response()->json($m->fresh());
    }

    public function reabrir(Request $r, int $id): JsonResponse
    {
        $m = $this->pago($r, $id, 'validar');
        $d = $r->validate(['motivo' => ['required', 'string', 'min:10', 'max:500']]);
        $m->forceFill(['sustento_estado' => 'Pendiente', 'conforme_por' => null, 'conforme_en' => null, 'sustentado_por' => null, 'sustentado_en' => null])->save();
        Auditoria::registrar('reabrir', self::R, $id, ['motivo' => $d['motivo'], 'sustento' => true]);

        return response()->json($m->fresh());
    }

    public function ajustes(Request $r): JsonResponse
    {
        $this->acceso->recurso($r->user(), self::R, 'ver');

        return response()->json($this->ajustes->todos());
    }

    /** Cambian los umbrales y las categorías genéricas Gerencia o quien tiene el permiso de revisar y aprobar. */
    public function guardarAjustes(Request $r): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), self::R, 'aprobar'), 403, 'No tiene permiso para cambiar estos ajustes');
        $d = $r->validate(['umbral_alta' => ['required', 'numeric', 'min:0'], 'umbral_media' => ['required', 'numeric', 'min:0', 'lte:umbral_alta'],
            'categorias_genericas' => ['required', 'array', 'max:30'], 'categorias_genericas.*' => ['string', 'max:80'],
            'caja_minima' => ['nullable', 'numeric', 'min:0'], 'caja_minima_empresas' => ['nullable', 'array', 'max:200'], 'caja_minima_empresas.*' => ['nullable', 'numeric', 'min:0']]);
        $d['caja_minima_empresas'] = array_filter($d['caja_minima_empresas'] ?? [], fn ($v) => $v !== null && $v !== '');
        array_key_exists('caja_minima', $d) || $d['caja_minima'] = null;
        $res = $this->ajustes->guardar($d);
        Auditoria::registrar('editar', null, null, ['ajustes_tesoreria' => $d]);

        return response()->json($res);
    }

    /** Abre un plan de acción para que Tesorería sustente los pagos pendientes del periodo. */
    public function planAccion(Request $r, PagosObservados $po): JsonResponse
    {
        abort_unless(Permisos::puede($r->user(), self::R, 'aprobar'), 403, 'No tiene permiso para asignar planes de acción');
        $f = $r->validate(['empresa_id' => ['nullable', 'integer'], 'periodo' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/']]);
        abort_unless(empty($f['empresa_id']) || Alcance::permiteEmpresas($r->user(), [$f['empresa_id']]), 403, 'No tiene asignada esa empresa');
        $t = $po->listar($r->user(), $f + ['estado' => 'Pendiente'])['tarjetas']['pendiente'];
        abort_if($t['cantidad'] === 0, 422, 'No hay pagos pendientes de sustento en ese periodo');
        $responsable = User::where('role', 'tesoreria')->where('activo', true)->orderBy('id')->value('id');
        $a = Alertas::abrir('POB', 'pagos-observados:'.$f['periodo'].':'.($f['empresa_id'] ?? 'todas'), [
            'area' => 'Tesorería', 'titulo' => sprintf('Sustentar %d pagos observados de %s', $t['cantidad'], $f['periodo']),
            'descripcion' => sprintf('Total pendiente de sustento: S/ %s. Adjuntar los documentos indicados en Pagos observados.', number_format($t['monto'], 2)),
            'importe' => $t['monto'], 'prioridad' => 'Alta', 'responsable_id' => $responsable, 'fecha_limite' => now()->addDays(7)->toDateString(),
            'origen_recurso' => self::R, 'empresa_id' => $f['empresa_id'] ?? null, 'creado_por' => $r->user()->id,
        ]);

        return response()->json($a, 201);
    }
}

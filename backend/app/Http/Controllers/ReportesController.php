<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Empresa;
use App\Registros\Alcance;
use App\Reportes\CatalogoReportes;
use App\Reportes\ExcelReporte;
use App\Reportes\InformeEjecutivo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reportes de gestión: cada uno respeta el alcance y los permisos del perfil e indica periodo, fecha, fuente, responsable y estado de validación. */
class ReportesController extends Controller
{
    private const POR_PAGINA = 15;

    public function __construct(private readonly CatalogoReportes $catalogo) {}

    public function indice(Request $r): JsonResponse
    {
        $d = $this->catalogo->disponibles($r->user());
        abort_if(! $d, 403, 'Su perfil no tiene reportes disponibles');

        return response()->json(['reportes' => $d]);
    }

    /** Informe ejecutivo corporativo: resumen de lo que el perfil puede ver, con la misma bitácora que los reportes. */
    public function ejecutivo(Request $r, InformeEjecutivo $informe): JsonResponse
    {
        $f = $r->validate(['periodo' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'empresa_id' => ['nullable', 'integer']]);
        abort_unless($informe->permitido($r->user()), 403, 'Su perfil no tiene reportes disponibles');
        $empresa = isset($f['empresa_id']) ? (int) $f['empresa_id'] : null;
        abort_unless(! $empresa || Alcance::permiteEmpresas($r->user(), [$empresa]), 403, 'No tiene asignada esa empresa');
        Auditoria::registrar('ver', 'reportes', null, ['reporte' => 'ejecutivo']);

        return response()->json($informe->generar($r->user(), $f['periodo'] ?? null, $empresa));
    }

    public function ver(Request $r, string $clave): JsonResponse
    {
        [$reporte, $meta] = $this->preparar($r, $clave);
        $pagina = max(1, (int) $r->query('pagina', 1));
        $p = new LengthAwarePaginator(array_slice($reporte['filas'], ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA), count($reporte['filas']), self::POR_PAGINA, $pagina);

        return response()->json($p->toArray() + ['titulo' => $reporte['titulo'], 'columnas' => $reporte['columnas'], 'meta' => $meta, 'avisos' => $reporte['avisos']]);
    }

    public function excel(Request $r, string $clave, ExcelReporte $excel): StreamedResponse
    {
        [$reporte, $meta, $visibles] = $this->preparar($r, $clave);
        abort_unless($this->catalogo->puedeExportar($r->user(), $visibles), 403, 'Su perfil no tiene permiso para esta acción');
        Auditoria::registrar('exportar', 'reportes', null, ['reporte' => $clave, 'filas' => count($reporte['filas'])]);

        return $excel->descargar($clave, $reporte, $meta);
    }

    /** @return array{0: array<string, mixed>, 1: array<string, string>, 2: list<string>} */
    private function preparar(Request $r, string $clave): array
    {
        abort_unless($this->catalogo->existe($clave), 404, 'Reporte no encontrado');
        $f = $r->validate(['periodo' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'empresa_id' => ['nullable', 'integer']]);
        $visibles = $this->catalogo->visibles($r->user(), $clave);
        abort_unless($visibles, 403, 'Su perfil no tiene permiso para esta acción');
        $empresa = isset($f['empresa_id']) ? (int) $f['empresa_id'] : null;
        abort_unless(! $empresa || Alcance::permiteEmpresas($r->user(), [$empresa]), 403, 'No tiene asignada esa empresa');

        $reporte = $this->catalogo->generar($r->user(), $clave, $f['periodo'] ?? null, $empresa);
        $validacion = $reporte['total_registros'] === 0 ? 'Sin datos'
            : ($reporte['sin_validar'] === null ? 'No aplica: el reporte no depende de la validación de los registros' : ($reporte['sin_validar'] > 0 ? "Incluye {$reporte['sin_validar']} registros sin validar" : 'Todos los registros validados'));
        $meta = ['Periodo' => $reporte['periodo'] ?? ($f['periodo'] ?? 'Todos'), 'Empresa' => $empresa ? Empresa::whereKey($empresa)->value('razon_social') : 'Todas las de su alcance',
            'Generado' => now()->format('d/m/Y H:i'), 'Responsable' => $r->user()->name, 'Fuente' => $reporte['fuente'], 'Estado de validación' => $validacion];

        return [$reporte, $meta, $visibles];
    }
}

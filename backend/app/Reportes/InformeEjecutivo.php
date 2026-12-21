<?php

namespace App\Reportes;

use App\Contabilidad\EstadoResultados;
use App\Inteligencia\Recomendaciones;
use App\Models\Empresa;
use App\Models\User;

/**
 * Informe ejecutivo corporativo: una sola vista que reúne lo más importante de los reportes de gestión.
 * Cada sección sale de las mismas fuentes que los reportes y solo aparece si el perfil puede verlas. Lo que no tiene dato queda vacío, nunca en cero.
 */
final class InformeEjecutivo
{
    private const MAX_FILAS = 5;

    public function __construct(private readonly CatalogoReportes $catalogo, private readonly Recomendaciones $recomendaciones, private readonly EstadoResultados $resultados) {}

    public function permitido(User $u): bool
    {
        return count($this->catalogo->disponibles($u)) > 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function generar(User $u, ?string $periodo, ?int $empresa): array
    {
        $periodo ??= now()->subMonth()->format('Y-m');
        $secciones = [];
        $avisos = [];

        if ($this->catalogo->visibles($u, 'financiero')) {
            $f = $this->catalogo->generar($u, 'financiero', $periodo, $empresa);
            $secciones['financiero'] = $this->financiero($f, $this->resultados->generar($u, $periodo, $empresa)['grupo']);
            $avisos = array_merge($avisos, $f['avisos']);
        }
        if ($this->catalogo->visibles($u, 'riesgos')) {
            $secciones['riesgos'] = $this->riesgos($this->catalogo->generar($u, 'riesgos', null, $empresa));
        }
        if ($this->catalogo->visibles($u, 'cumplimiento')) {
            $secciones['planes'] = $this->planes($this->catalogo->generar($u, 'cumplimiento', null, $empresa));
        }
        if ($this->catalogo->visibles($u, 'obligaciones')) {
            $o = $this->catalogo->generar($u, 'obligaciones', null, $empresa);
            $vencidas = count(array_filter($o['filas'], fn ($x) => $x['dias'] < 0));
            $secciones['obligaciones'] = ['total' => count($o['filas']), 'vencidas' => $vencidas, 'proximas' => array_slice($o['filas'], 0, self::MAX_FILAS)];
        }
        if ($this->catalogo->visibles($u, 'calidad')) {
            $c = $this->catalogo->generar($u, 'calidad', null, $empresa);
            $secciones['calidad'] = ['registros' => $c['total_registros'], 'sin_validar' => $c['sin_validar'],
                'validados' => $c['total_registros'] ? round(($c['total_registros'] - $c['sin_validar']) / $c['total_registros'] * 100, 1) : null,
                'observados' => array_sum(array_column($c['filas'], 'observados'))];
        }
        if (Recomendaciones::autorizado($u)) {
            $h = $this->recomendaciones->generar($u, $empresa)['hallazgos'];
            $secciones['hallazgos'] = ['total' => count($h), 'criticos' => count(array_filter($h, fn ($x) => $x['prioridad'] === 'Crítica')),
                'principales' => array_map(fn ($x) => array_intersect_key($x, array_flip(['prioridad', 'problema', 'datos', 'empresa', 'accion', 'impacto'])), array_slice($h, 0, self::MAX_FILAS))];
        }

        return ['periodo' => $periodo, 'empresa' => $empresa ? Empresa::whereKey($empresa)->value('razon_social') : 'Todas las de su alcance',
            'generado' => now()->format('d/m/Y H:i'), 'responsable' => $u->name, 'secciones' => $secciones, 'avisos' => array_values(array_unique($avisos)),
            'nota' => 'Cifras tomadas de los registros del sistema. Las tasas, normas y criterios tributarios los valida el Contador.'];
    }

    /**
     * Cifras del grupo con las ventas entre empresas ya eliminadas, como en Rentabilidad. Con una sola empresa, las de esa empresa.
     * Las empresas sin datos se cuentan aparte y no suman cero.
     *
     * @param  array{estado: string, valores: array<string, float>}|null  $grupo
     */
    private function financiero(array $f, ?array $grupo): array
    {
        $con = array_values(array_filter($f['filas'], fn ($x) => $x['estado'] !== 'Sin datos' && $x['ingresos'] !== null));
        $suma = fn (string $k) => $con ? round(array_sum(array_map(fn ($x) => (float) ($x[$k] ?? 0), $con)), 2) : null;
        $valor = fn (string $k) => $con ? ($grupo ? round((float) ($grupo['valores'][$k] ?? 0), 2) : $suma($k)) : null;
        $ingresos = $valor('ingresos');
        $neta = $valor('utilidad_neta');

        return [
            'empresas' => count($f['filas']), 'con_datos' => count($con), 'preliminares' => count(array_filter($con, fn ($x) => $x['estado'] === 'Preliminar')),
            'ingresos' => $ingresos, 'utilidad_operativa' => $valor('utilidad_operativa'), 'utilidad_neta' => $neta,
            'margen_neto' => ($ingresos && $ingresos > 0) ? round($neta / $ingresos * 100, 1) : null, 'eliminado' => (bool) $grupo,
            'detalle' => array_map(fn ($x) => ['empresa' => $x['empresa'], 'ingresos' => $x['ingresos'], 'utilidad_neta' => $x['utilidad_neta'], 'estado' => $x['estado']], $f['filas']),
        ];
    }

    private function riesgos(array $r): array
    {
        $por = ['Crítico' => 0, 'Alto' => 0, 'Medio' => 0, 'Bajo' => 0];
        foreach ($r['filas'] as $x) {
            $por[$x['nivel']] = ($por[$x['nivel']] ?? 0) + 1;
        }

        return ['total' => count($r['filas']), 'por_nivel' => $por,
            'principales' => array_slice(array_values(array_filter($r['filas'], fn ($x) => in_array($x['nivel'], ['Crítico', 'Alto'], true))), 0, self::MAX_FILAS)];
    }

    private function planes(array $c): array
    {
        $estados = [];
        foreach ($c['filas'] as $x) {
            $estados[$x['estado']] = ($estados[$x['estado']] ?? 0) + 1;
        }

        return ['total' => count($c['filas']), 'por_estado' => $estados, 'vencidos' => $estados['Vencida'] ?? 0];
    }
}

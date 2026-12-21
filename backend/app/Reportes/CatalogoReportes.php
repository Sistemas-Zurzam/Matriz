<?php

namespace App\Reportes;

use App\Calendario\CalendarioObligaciones;
use App\Contabilidad\EstadoResultados;
use App\Models\Alerta;
use App\Models\Dotacion;
use App\Models\Empresa;
use App\Models\ExpedienteLegal;
use App\Models\OperacionVinculada;
use App\Models\Proceso;
use App\Models\RhObligacion;
use App\Models\Riesgo;
use App\Models\Tributo;
use App\Models\User;
use App\Registros\Alcance;
use App\Registros\Permisos;
use App\Registros\Recursos;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de reportes de gestión. Cada reporte sale de los registros del sistema y respeta el alcance y los permisos del perfil:
 * se ve con permiso «ver» sobre sus fuentes y se exporta con permiso «exportar». Lo que no tiene dato queda vacío, nunca en cero.
 */
final class CatalogoReportes
{
    /** Tipos de columna: texto, moneda, porcentaje, fecha, entero. */
    private const DEFINICIONES = [
        'financiero' => ['Informe financiero mensual', ['contab-resultados'], true],
        'rentabilidad' => ['Informe de rentabilidad', ['contab-resultados'], true],
        'tributario' => ['Informe tributario', ['tributos'], false],
        'laboral' => ['Informe laboral', ['dotacion'], false],
        'contingencias' => ['Informe de contingencias', ['rh-obligaciones', 'legal', 'tributos'], false],
        'vinculadas' => ['Informe de operaciones vinculadas', ['operaciones-vinculadas'], false],
        'riesgos' => ['Informe de riesgos', ['riesgos'], false],
        'cumplimiento' => ['Informe de cumplimiento', ['alertas'], false],
        'procesos' => ['Informe de avance de procesos', ['procesos'], false],
        'obligaciones' => ['Informe de obligaciones próximas', ['tributos', 'cobros-pagos', 'deudas', 'rh-obligaciones', 'legal', 'riesgos', 'alertas'], false],
        'calidad' => ['Informe de calidad de información', [], false],
    ];

    public function __construct(private readonly EstadoResultados $resultados, private readonly CalendarioObligaciones $calendario) {}

    /** @return list<array{clave: string, titulo: string, periodo: bool, exportar: bool}> */
    public function disponibles(User $u): array
    {
        $r = [];
        foreach (self::DEFINICIONES as $clave => [$titulo, $fuentes, $periodo]) {
            $visibles = $this->visibles($u, $clave, $fuentes);
            if ($visibles) {
                $r[] = ['clave' => $clave, 'titulo' => $titulo, 'periodo' => $periodo, 'exportar' => $this->puedeExportar($u, $visibles)];
            }
        }

        return $r;
    }

    public function puedeExportar(User $u, array $visibles): bool
    {
        return $visibles && collect($visibles)->every(fn ($m) => Permisos::puede($u, $m, 'exportar'));
    }

    /** @return list<string> Fuentes que el perfil puede ver (las de «calidad» son todas las que valida). */
    public function visibles(User $u, string $clave, ?array $fuentes = null): array
    {
        $fuentes ??= self::DEFINICIONES[$clave][1] ?? [];
        if ($clave === 'calidad') {
            $fuentes = array_keys($this->validables());
        }
        $ok = array_values(array_filter($fuentes, fn ($m) => Permisos::puede($u, $m, 'ver')));
        $cualquiera = in_array($clave, ['contingencias', 'obligaciones', 'calidad'], true);

        return $cualquiera ? $ok : (count($ok) === count($fuentes) ? $ok : []);
    }

    public function existe(string $clave): bool
    {
        return isset(self::DEFINICIONES[$clave]);
    }

    /**
     * @return array{titulo: string, fuente: string, columnas: list<array{clave: string, titulo: string, tipo: string}>, filas: list<array<string, mixed>>, total_registros: int, sin_validar: ?int, avisos: list<string>}
     */
    public function generar(User $u, string $clave, ?string $periodo, ?int $empresa): array
    {
        $visibles = $this->visibles($u, $clave);
        $r = match ($clave) {
            'financiero' => $this->financiero($u, $periodo, $empresa, false),
            'rentabilidad' => $this->financiero($u, $periodo, $empresa, true),
            'tributario' => $this->tributario($u, $periodo, $empresa),
            'laboral' => $this->laboral($u, $periodo, $empresa),
            'contingencias' => $this->contingencias($u, $empresa, $visibles),
            'vinculadas' => $this->vinculadas($u, $periodo, $empresa),
            'riesgos' => $this->riesgos($u, $empresa),
            'cumplimiento' => $this->cumplimiento($u, $empresa),
            'procesos' => $this->procesos($u, $empresa),
            'obligaciones' => $this->obligaciones($u, $empresa),
            'calidad' => $this->calidad($u, $empresa, $visibles),
        };

        return $r + ['titulo' => self::DEFINICIONES[$clave][0], 'avisos' => []] + ['sin_validar' => null, 'total_registros' => count($r['filas'])];
    }

    private function col(string $clave, string $titulo, string $tipo = 'texto'): array
    {
        return ['clave' => $clave, 'titulo' => $titulo, 'tipo' => $tipo];
    }

    private function nombres(): array
    {
        return Empresa::pluck('razon_social', 'id')->all();
    }

    private function q(User $u, string $modelo, string $recurso, ?int $empresa)
    {
        return Alcance::aplicar($modelo::query(), $recurso, $u)->when($empresa, fn ($x) => $x->where('empresa_id', $empresa));
    }

    private function sinValidar($registros): int
    {
        return $registros->filter(fn ($x) => ! in_array($x->estado, ['Validado', 'Cerrado'], true))->count();
    }

    private function fecha(mixed $v): ?string
    {
        return $v ? substr((string) $v, 0, 10) : null;
    }

    private function num(mixed $v): ?float
    {
        return $v === null ? null : round((float) $v, 2);
    }

    private function financiero(User $u, ?string $periodo, ?int $empresa, bool $rentabilidad): array
    {
        $periodo ??= now()->subMonth()->format('Y-m');
        $e = $this->resultados->generar($u, $periodo, $empresa);
        $filas = [];
        foreach ($e['columnas'] as $c) {
            $v = $c['valores'];
            $sinDatos = $c['estado'] === 'Sin datos';
            $n = fn ($k) => $sinDatos ? null : $this->num($v[$k] ?? null);
            $pct = fn ($k) => ($sinDatos || ! ($v['ingresos'] ?? 0) || $v['ingresos'] <= 0) ? null : round($v[$k] / $v['ingresos'] * 100, 1);
            $filas[] = $rentabilidad
                ? ['empresa' => $c['nombre'], 'ingresos' => $n('ingresos'), 'utilidad_bruta' => $n('utilidad_bruta'), 'margen_bruto' => $pct('utilidad_bruta'), 'utilidad_neta' => $n('utilidad_neta'), 'margen_neto' => $pct('utilidad_neta'), 'estado' => $c['estado']]
                : ['empresa' => $c['nombre'], 'ingresos' => $n('ingresos'), 'costos_directos' => $n('costos_directos'), 'utilidad_bruta' => $n('utilidad_bruta'), 'gastos_operativos' => $n('gastos_operativos'),
                    'utilidad_operativa' => $n('utilidad_operativa'), 'gastos_financieros' => $n('gastos_financieros'), 'impuesto_renta' => $n('impuesto_renta'), 'utilidad_neta' => $n('utilidad_neta'), 'estado' => $c['estado']];
        }
        $columnas = $rentabilidad
            ? [$this->col('empresa', 'Empresa'), $this->col('ingresos', 'Ventas', 'moneda'), $this->col('utilidad_bruta', 'Margen bruto', 'moneda'), $this->col('margen_bruto', 'Margen bruto %', 'porcentaje'),
                $this->col('utilidad_neta', 'Utilidad neta', 'moneda'), $this->col('margen_neto', 'Rentabilidad %', 'porcentaje'), $this->col('estado', 'Estado de los datos')]
            : [$this->col('empresa', 'Empresa'), $this->col('ingresos', 'Ingresos', 'moneda'), $this->col('costos_directos', 'Costo directo', 'moneda'), $this->col('utilidad_bruta', 'Utilidad bruta', 'moneda'),
                $this->col('gastos_operativos', 'Gastos operativos', 'moneda'), $this->col('utilidad_operativa', 'Utilidad operativa', 'moneda'), $this->col('gastos_financieros', 'Gastos financieros', 'moneda'),
                $this->col('impuesto_renta', 'Impuesto a la renta', 'moneda'), $this->col('utilidad_neta', 'Utilidad neta', 'moneda'), $this->col('estado', 'Estado de los datos')];
        $estados = array_column($filas, 'estado');

        return ['fuente' => "Resultados contables del periodo $periodo", 'columnas' => $columnas, 'filas' => $filas, 'periodo' => $periodo,
            'sin_validar' => count(array_filter($estados, fn ($x) => in_array($x, ['Preliminar', 'Sin datos'], true))), 'avisos' => $e['avisos']];
    }

    private function tributario(User $u, ?string $periodo, ?int $empresa): array
    {
        $x = $this->q($u, Tributo::class, 'tributos', $empresa)->when($periodo, fn ($q) => $q->where('periodo', $periodo))->with('empresa:id,razon_social')->orderBy('fecha_vencimiento')->get();

        return ['fuente' => 'Registro de tributos', 'sin_validar' => $this->sinValidar($x), 'columnas' => [$this->col('empresa', 'Empresa'), $this->col('periodo', 'Periodo'), $this->col('tributo', 'Tributo'), $this->col('estado_declaracion', 'Declaración'),
            $this->col('base_imponible', 'Base imponible', 'moneda'), $this->col('determinado', 'Determinado', 'moneda'), $this->col('pagado', 'Pagado', 'moneda'), $this->col('saldo', 'Saldo por pagar', 'moneda'),
            $this->col('multas', 'Multas e intereses', 'moneda'), $this->col('vence', 'Vence', 'fecha')],
            'filas' => $x->map(fn ($t) => ['empresa' => $t->empresa?->razon_social, 'periodo' => $t->periodo, 'tributo' => $t->tributo, 'estado_declaracion' => $t->estado_declaracion, 'base_imponible' => $this->num($t->base_imponible),
                'determinado' => $this->num($t->determinado), 'pagado' => $this->num($t->pagado), 'saldo' => $this->num($t->saldo_por_pagar), 'multas' => $this->num($t->multas_intereses), 'vence' => $this->fecha($t->fecha_vencimiento)])->all()];
    }

    private function laboral(User $u, ?string $periodo, ?int $empresa): array
    {
        $x = $this->q($u, Dotacion::class, 'dotacion', $empresa)->when($periodo, fn ($q) => $q->where('periodo', $periodo))->with('empresa:id,razon_social')->orderBy('periodo')->get();

        return ['fuente' => 'Registro de dotación', 'sin_validar' => $this->sinValidar($x), 'columnas' => [$this->col('empresa', 'Empresa'), $this->col('periodo', 'Periodo'), $this->col('area', 'Área'), $this->col('modalidad', 'Modalidad'),
            $this->col('personas', 'Personas', 'entero'), $this->col('remuneracion', 'Remuneraciones', 'moneda'), $this->col('aportes', 'Aportes', 'moneda'), $this->col('provision', 'Provisiones', 'moneda'),
            $this->col('otros', 'Otros', 'moneda'), $this->col('costo_total', 'Costo total', 'moneda')],
            'filas' => $x->map(fn ($d) => ['empresa' => $d->empresa?->razon_social, 'periodo' => $d->periodo, 'area' => $d->area, 'modalidad' => $d->modalidad, 'personas' => $d->personas, 'remuneracion' => $this->num($d->remuneracion),
                'aportes' => $this->num($d->aportes), 'provision' => $this->num($d->provision), 'otros' => $this->num($d->otros), 'costo_total' => $this->num($d->costo_total)])->all()];
    }

    private function contingencias(User $u, ?int $empresa, array $visibles): array
    {
        $n = $this->nombres();
        $filas = [];
        $reg = collect();
        if (in_array('rh-obligaciones', $visibles, true)) {
            $x = $this->q($u, RhObligacion::class, 'rh-obligaciones', $empresa)->where(fn ($w) => $w->whereNull('estado_caso')->orWhere('estado_caso', '!=', 'Atendido'))->get();
            $reg = $reg->concat($x);
            foreach ($x as $o) {
                $filas[] = ['origen' => 'Laboral', 'empresa' => $n[$o->empresa_id] ?? null, 'caso' => "{$o->categoria} · {$o->caso}", 'importe' => $this->num($o->monto), 'evaluacion' => $o->base_importe, 'vence' => $this->fecha($o->vencimiento)];
            }
        }
        if (in_array('legal', $visibles, true)) {
            $x = $this->q($u, ExpedienteLegal::class, 'legal', $empresa)->where('estado_expediente', '!=', 'Cerrado')->get();
            $reg = $reg->concat($x);
            foreach ($x as $l) {
                $filas[] = ['origen' => 'Legal', 'empresa' => $n[$l->empresa_id] ?? null, 'caso' => "{$l->tipo_caso} · {$l->codigo_expediente}", 'importe' => $this->num($l->impacto), 'evaluacion' => $l->probabilidad, 'vence' => $this->fecha($l->plazo)];
            }
        }
        if (in_array('tributos', $visibles, true)) {
            $x = $this->q($u, Tributo::class, 'tributos', $empresa)->where('multas_intereses', '>', 0)->get();
            $reg = $reg->concat($x);
            foreach ($x as $t) {
                $filas[] = ['origen' => 'Tributaria', 'empresa' => $n[$t->empresa_id] ?? null, 'caso' => "{$t->tributo} · {$t->periodo}", 'importe' => $this->num($t->multas_intereses), 'evaluacion' => $t->estado_declaracion, 'vence' => $this->fecha($t->fecha_vencimiento)];
            }
        }

        return ['fuente' => 'Obligaciones laborales, expedientes legales y multas tributarias', 'sin_validar' => $this->sinValidar($reg), 'columnas' => [$this->col('origen', 'Origen'), $this->col('empresa', 'Empresa'), $this->col('caso', 'Caso'),
            $this->col('importe', 'Importe estimado', 'moneda'), $this->col('evaluacion', 'Evaluación'), $this->col('vence', 'Vence', 'fecha')], 'filas' => $filas];
    }

    private function vinculadas(User $u, ?string $periodo, ?int $empresa): array
    {
        $x = Alcance::aplicar(OperacionVinculada::query(), 'operaciones-vinculadas', $u)->when($periodo, fn ($q) => $q->where('periodo', $periodo))
            ->when($empresa, fn ($q) => $q->where(fn ($w) => $w->where('empresa_origen_id', $empresa)->orWhere('empresa_destino_id', $empresa)))->orderBy('periodo')->get();
        $n = $this->nombres();

        return ['fuente' => 'Registro de operaciones vinculadas', 'sin_validar' => $this->sinValidar($x), 'columnas' => [$this->col('periodo', 'Periodo'), $this->col('prestadora', 'Prestadora'), $this->col('receptora', 'Receptora'),
            $this->col('servicio', 'Servicio'), $this->col('costo_real', 'Costo real', 'moneda'), $this->col('base_imponible', 'Base imponible', 'moneda'), $this->col('igv', 'IGV', 'moneda'), $this->col('total', 'Total', 'moneda'),
            $this->col('margen', 'Margen', 'moneda')],
            'filas' => $x->map(fn ($o) => ['periodo' => $o->periodo, 'prestadora' => $n[$o->empresa_origen_id] ?? null, 'receptora' => $n[$o->empresa_destino_id] ?? null, 'servicio' => $o->servicio, 'costo_real' => $this->num($o->costo_real),
                'base_imponible' => $this->num($o->base_imponible), 'igv' => $this->num($o->igv), 'total' => $this->num($o->total), 'margen' => $this->num($o->margen)])->all()];
    }

    private function riesgos(User $u, ?int $empresa): array
    {
        $x = $this->q($u, Riesgo::class, 'riesgos', $empresa)->with('empresa:id,razon_social')->get()->sortByDesc(fn ($r) => $r->probabilidad_riesgo * $r->impacto_riesgo);

        return ['fuente' => 'Matriz de riesgos', 'sin_validar' => $this->sinValidar($x), 'columnas' => [$this->col('riesgo', 'Riesgo'), $this->col('empresa', 'Empresa'), $this->col('categoria', 'Categoría'), $this->col('probabilidad', 'Prob.', 'entero'),
            $this->col('impacto', 'Impacto', 'entero'), $this->col('nivel', 'Nivel'), $this->col('accion', 'Acción correctiva'), $this->col('responsable', 'Responsable'), $this->col('limite', 'Fecha límite', 'fecha'), $this->col('estado_riesgo', 'Estado')],
            'filas' => $x->map(fn ($r) => ['riesgo' => $r->riesgo_identificado, 'empresa' => $r->empresa?->razon_social, 'categoria' => $r->categoria, 'probabilidad' => $r->probabilidad_riesgo, 'impacto' => $r->impacto_riesgo, 'nivel' => $r->nivel_riesgo,
                'accion' => $r->accion_correctiva, 'responsable' => $r->responsable, 'limite' => $this->fecha($r->fecha_limite), 'estado_riesgo' => $r->estado_riesgo])->values()->all()];
    }

    private function cumplimiento(User $u, ?int $empresa): array
    {
        $x = $this->q($u, Alerta::class, 'alertas', $empresa)->with('responsable')->orderBy('fecha_limite')->get();

        return ['fuente' => 'Alertas y planes de acción', 'columnas' => [$this->col('actividad', 'Actividad'), $this->col('responsable', 'Responsable'), $this->col('limite', 'Fecha límite', 'fecha'), $this->col('estado', 'Estado'), $this->col('evidencia', 'Evidencia')],
            'filas' => $x->map(fn ($a) => ['actividad' => $a->titulo, 'responsable' => $a->responsable?->name, 'limite' => $this->fecha($a->fecha_limite), 'estado' => $a->vencida ? 'Vencida' : $a->estado,
                'evidencia' => $a->referencia_evidencia ?: ($a->tiene_archivo ? 'Con archivo' : 'Sin evidencia')])->all()];
    }

    private function procesos(User $u, ?int $empresa): array
    {
        $x = $this->q($u, Proceso::class, 'procesos', $empresa)->with('empresa:id,razon_social')->orderBy('departamento')->get();

        return ['fuente' => 'Catálogo de procesos', 'sin_validar' => $this->sinValidar($x), 'columnas' => [$this->col('empresa', 'Empresa'), $this->col('departamento', 'Departamento'), $this->col('proceso', 'Proceso'), $this->col('frecuencia', 'Frecuencia'),
            $this->col('version', 'Versión'), $this->col('deficiencias', 'Deficiencias'), $this->col('estado', 'Estado')],
            'filas' => $x->map(fn ($p) => ['empresa' => $p->empresa?->razon_social, 'departamento' => $p->departamento, 'proceso' => $p->proceso, 'frecuencia' => $p->frecuencia, 'version' => $p->version, 'deficiencias' => $p->deficiencias, 'estado' => $p->estado])->all()];
    }

    private function obligaciones(User $u, ?int $empresa): array
    {
        $ev = array_values(array_filter($this->calendario->eventos($u, $empresa), fn ($e) => $e['dias'] <= 30));

        return ['fuente' => 'Calendario corporativo de obligaciones (vencidas y a 30 días)', 'columnas' => [$this->col('fecha', 'Fecha', 'fecha'), $this->col('dias', 'Días', 'entero'), $this->col('tipo', 'Tipo'), $this->col('obligacion', 'Obligación'),
            $this->col('empresa', 'Empresa'), $this->col('importe', 'Importe', 'moneda'), $this->col('responsable', 'Responsable'), $this->col('alerta', 'Alerta')],
            'filas' => array_map(fn ($e) => array_intersect_key($e, array_flip(['fecha', 'dias', 'tipo', 'obligacion', 'empresa', 'importe', 'responsable', 'alerta'])), $ev)];
    }

    /** @return array<string, string> recurso → título, de los recursos con flujo de validación */
    private function validables(): array
    {
        $r = [];
        foreach (Recursos::recursos() as $k => $d) {
            if (empty($d['sin_validacion']) && isset(Recursos::TITULOS[$k])) {
                $r[$k] = Recursos::TITULOS[$k];
            }
        }

        return $r;
    }

    private function calidad(User $u, ?int $empresa, array $visibles): array
    {
        $def = Recursos::recursos();
        $filas = [];
        $sumaTotal = 0;
        $sumaValidados = 0;
        foreach ($visibles as $k) {
            $m = $def[$k]['modelo'];
            $tabla = (new $m)->getTable();
            if (! Schema::hasColumn($tabla, 'estado')) {
                continue;
            }
            $q = Alcance::aplicar($m::query(), $k, $u)->when($empresa && Schema::hasColumn($tabla, 'empresa_id'), fn ($x) => $x->where('empresa_id', $empresa));
            $total = (clone $q)->count();
            $val = (clone $q)->whereIn('estado', ['Validado', 'Cerrado'])->count();
            $sus = Schema::hasColumn($tabla, 'sustento') ? (clone $q)->where(fn ($w) => $w->whereNotNull('sustento')->where('sustento', '!=', '')->orWhereNotNull('sustento_archivo'))->count() : null;
            $sumaTotal += $total;
            $sumaValidados += $val;
            $filas[] = ['informacion' => Recursos::TITULOS[$k], 'registros' => $total, 'validados' => $total ? round($val / $total * 100, 1) : null, 'con_sustento' => ($total && $sus !== null) ? round($sus / $total * 100, 1) : null,
                'observados' => (clone $q)->where('estado', 'Observado')->count()];
        }

        return ['fuente' => 'Estado de validación y sustento de los registros', 'total_registros' => $sumaTotal, 'sin_validar' => $sumaTotal - $sumaValidados, 'columnas' => [$this->col('informacion', 'Información'), $this->col('registros', 'Registros', 'entero'), $this->col('validados', 'Validados %', 'porcentaje'),
            $this->col('con_sustento', 'Con sustento %', 'porcentaje'), $this->col('observados', 'Observados', 'entero')], 'filas' => $filas];
    }
}

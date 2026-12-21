<?php

namespace Tests\Feature;

use App\Models\ContabResultado;
use App\Models\Dotacion;
use App\Models\Empresa;
use App\Models\ItemCatalogo;
use App\Models\RhIndicador;
use App\Models\RhObligacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Resumen agregado de Recursos Humanos: costos por empresa, departamento y modalidad, y obligaciones laborales. */
class RecursosHumanosResumenTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function dotacion(Empresa $e, string $periodo, string $modalidad, int $personas, array $importes = []): void
    {
        $dep = ItemCatalogo::firstOrCreate(['tipo' => 'departamento', 'nombre' => 'Operaciones']);
        Dotacion::forceCreate(['empresa_id' => $e->id, 'periodo' => $periodo, 'area_id' => $dep->id, 'modalidad' => $modalidad, 'personas' => $personas, 'estado' => 'Registrado']
            + $importes + ['remuneracion' => 1000, 'aportes' => 100, 'provision' => 200, 'otros' => 0]);
    }

    public function test_resume_costos_personas_y_filas_incompletas_sin_asumir_cero(): void
    {
        $e = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
        $this->dotacion($e, '2026-10', 'Planilla', 3);
        $this->dotacion($e, '2026-11', 'Planilla', 4);
        $this->dotacion($e, '2026-11', 'Honorarios', 2, ['aportes' => null]);
        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');

        $r = $this->getJson('/api/recursos-humanos/resumen?anio=2026')->assertOk();
        $r->assertJsonPath('ultimo_periodo', '2026-11')
            ->assertJsonPath('totales.costo', 2600)
            ->assertJsonPath('totales.incompletas', 1)
            ->assertJsonPath('totales.personas', 6)
            ->assertJsonPath('totales.planilla', 4)
            ->assertJsonPath('totales.terceros', 2)
            ->assertJsonPath('estado', 'Preliminar')
            ->assertJsonPath('por_empresa.0.grupo', 'LIVEX SAC')
            ->assertJsonPath('por_departamento.0.grupo', 'Operaciones')
            ->assertJsonCount(2, 'mensual');
        $this->getJson('/api/recursos-humanos/resumen?anio=2026&mes=10')->assertJsonPath('totales.costo', 1300)->assertJsonPath('totales.personas', 3);
    }

    public function test_lista_obligaciones_criticas_y_proximas_pero_no_las_atendidas(): void
    {
        Carbon::setTestNow('2026-12-17');
        $e = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
        $base = ['empresa_id' => $e->id, 'categoria' => 'CTS', 'estado' => 'Registrado'];
        RhObligacion::forceCreate($base + ['caso' => 'CTS noviembre', 'vencimiento' => '2026-12-10', 'prioridad' => 'Alta', 'estado_caso' => 'Pendiente']);
        RhObligacion::forceCreate($base + ['caso' => 'Reclamo', 'prioridad' => 'Crítica']);
        RhObligacion::forceCreate($base + ['caso' => 'Atendida', 'vencimiento' => '2026-12-10', 'estado_caso' => 'Atendido']);
        RhObligacion::forceCreate($base + ['caso' => 'Lejana', 'vencimiento' => '2027-12-10', 'prioridad' => 'Baja']);
        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');

        $r = $this->getJson('/api/recursos-humanos/resumen?anio=2026')->assertOk();
        $r->assertJsonPath('obligaciones.pendientes', 3)->assertJsonPath('obligaciones.criticas', 1)->assertJsonCount(2, 'obligaciones.lista')
            ->assertJsonPath('obligaciones.lista.0.caso', 'CTS noviembre')->assertJsonPath('obligaciones.lista.0.dias', -7);
    }

    public function test_contratos_por_vencer_en_tramos_y_cumplimiento_de_lo_vencido(): void
    {
        Carbon::setTestNow('2026-12-17');
        $e = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
        $c = ['empresa_id' => $e->id, 'categoria' => 'Contratos', 'estado' => 'Registrado', 'estado_caso' => 'Pendiente'];
        RhObligacion::forceCreate($c + ['caso' => 'A', 'vencimiento' => '2026-12-01', 'personas' => 2]);
        RhObligacion::forceCreate($c + ['caso' => 'B', 'vencimiento' => '2027-01-10', 'personas' => 3]);
        RhObligacion::forceCreate($c + ['caso' => 'C', 'vencimiento' => '2027-02-05', 'personas' => 1]);
        RhObligacion::forceCreate($c + ['caso' => 'D', 'vencimiento' => '2027-03-01']);
        RhObligacion::forceCreate($c + ['caso' => 'E', 'vencimiento' => '2028-01-01', 'personas' => 9]);
        RhObligacion::forceCreate($c + ['caso' => 'F']);
        RhObligacion::forceCreate(['estado_caso' => 'Atendido'] + $c + ['caso' => 'G', 'vencimiento' => '2026-11-01']);
        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');

        $r = $this->getJson('/api/recursos-humanos/resumen?anio=2026')->assertOk();
        $r->assertJsonPath('contratos.vencidos', ['casos' => 1, 'personas' => 2])->assertJsonPath('contratos.hasta_30.personas', 3)->assertJsonPath('contratos.hasta_60.casos', 1)
            ->assertJsonPath('contratos.hasta_90.casos', 1)->assertJsonPath('contratos.sin_fecha', 1);
        $r->assertJsonPath('cumplimiento.vencidas', 2)->assertJsonPath('cumplimiento.atendidas', 1)->assertJsonPath('cumplimiento.porcentaje', 50);
    }

    public function test_sin_obligaciones_vencidas_no_hay_porcentaje_de_cumplimiento(): void
    {
        Carbon::setTestNow('2026-12-17');
        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');

        $this->getJson('/api/recursos-humanos/resumen?anio=2026')->assertOk()->assertJsonPath('cumplimiento.porcentaje', null);
    }

    public function test_beneficios_separan_confirmado_estimado_y_por_determinar_y_traen_la_provision(): void
    {
        Carbon::setTestNow('2026-12-17');
        $e = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
        $this->dotacion($e, '2026-11', 'Planilla', 4);
        $c = ['empresa_id' => $e->id, 'categoria' => 'CTS', 'estado' => 'Registrado', 'estado_caso' => 'Pendiente'];
        RhObligacion::forceCreate($c + ['caso' => 'CTS 1', 'monto' => 1000, 'base_importe' => 'Confirmado']);
        RhObligacion::forceCreate($c + ['caso' => 'CTS 2', 'monto' => 500, 'base_importe' => 'Estimado']);
        RhObligacion::forceCreate($c + ['caso' => 'CTS 3']);
        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');

        $r = $this->getJson('/api/recursos-humanos/resumen?anio=2026')->assertOk();
        $cts = collect($r->json('beneficios.pendientes'))->firstWhere('categoria', 'CTS');
        $this->assertEquals(['casos' => 3, 'confirmado' => 1000, 'estimado' => 500, 'por_determinar' => 1], collect($cts)->only(['casos', 'confirmado', 'estimado', 'por_determinar'])->all());
        $r->assertJsonPath('beneficios.provision_registrada', 200);
    }

    public function test_ausentismo_y_rotacion_se_cargan_como_registro_y_se_promedian_sin_asumir_cero(): void
    {
        $a = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'A SAC']);
        $b = Empresa::forceCreate(['ruc' => '20100000025', 'razon_social' => 'B SAC']);
        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');
        $this->postJson('/api/rh-indicadores', ['empresa_id' => $a->id, 'periodo' => '2026-11', 'ausentismo' => 4, 'rotacion' => 2])->assertCreated();
        $this->postJson('/api/rh-indicadores', ['empresa_id' => $b->id, 'periodo' => '2026-11', 'ausentismo' => 2])->assertCreated();

        $this->postJson('/api/rh-indicadores', ['empresa_id' => $a->id, 'periodo' => '2026-11', 'ausentismo' => 1])->assertUnprocessable();
        $this->postJson('/api/rh-indicadores', ['empresa_id' => $a->id, 'periodo' => '2026-12'])->assertUnprocessable();
        $this->postJson('/api/rh-indicadores', ['empresa_id' => $a->id, 'periodo' => '2026-12', 'ausentismo' => 120])->assertUnprocessable();

        $r = $this->getJson('/api/recursos-humanos/resumen?anio=2026')->assertOk();
        $r->assertJsonPath('indicadores.ultimo_periodo', '2026-11')->assertJsonPath('indicadores.ausentismo', 3)->assertJsonPath('indicadores.rotacion', 2);
        $this->assertSame(2, RhIndicador::count());
    }

    public function test_productividad_es_ingresos_propios_por_trabajador_y_solo_para_quien_ve_resultados(): void
    {
        $a = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'A SAC']);
        $b = Empresa::forceCreate(['ruc' => '20100000025', 'razon_social' => 'B SAC']);
        $this->dotacion($a, '2026-11', 'Planilla', 4);
        $this->dotacion($b, '2026-11', 'Planilla', 5);
        $res = ['periodo' => '2026-11', 'cuenta_contable' => '70', 'concepto_contable' => 'Ventas', 'clasificacion' => 'Ingreso', 'estado' => 'Registrado'];
        ContabResultado::forceCreate($res + ['empresa_id' => $a->id, 'importe_sin_igv' => 8000]);
        ContabResultado::forceCreate($res + ['empresa_id' => $a->id, 'importe_sin_igv' => 5000, 'vinculada' => true]);

        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');
        $this->getJson('/api/recursos-humanos/resumen?anio=2026')->assertOk()->assertJsonPath('productividad', null);

        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $r = $this->getJson('/api/recursos-humanos/resumen?anio=2026')->assertOk();
        $r->assertJsonPath('productividad.ingresos_por_trabajador', 2000)->assertJsonPath('productividad.empresas_con_dato', 1);
        $this->assertNull(collect($r->json('productividad.por_empresa'))->firstWhere('empresa', 'B SAC')['ingresos_por_trabajador']);
        $this->assertEquals(2000, collect($r->json('productividad.por_empresa'))->firstWhere('empresa', 'A SAC')['ingresos_por_trabajador']);
    }

    public function test_cuadre_compara_el_costo_laboral_con_las_cuentas_62_sin_asumir_cero(): void
    {
        $a = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'A SAC']);
        $b = Empresa::forceCreate(['ruc' => '20100000025', 'razon_social' => 'B SAC']);
        $c = Empresa::forceCreate(['ruc' => '20100000033', 'razon_social' => 'C SAC']);
        foreach ([$a, $b, $c] as $e) {
            $this->dotacion($e, '2026-11', 'Planilla', 4);              // costo total 1300 cada una
        }
        $this->dotacion($c, '2026-12', 'Planilla', 4);                  // diciembre aún sin contabilidad
        $res = ['periodo' => '2026-11', 'concepto_contable' => 'Sueldos', 'clasificacion' => 'Gasto operativo', 'estado' => 'Registrado'];
        ContabResultado::forceCreate($res + ['empresa_id' => $a->id, 'cuenta_contable' => '621', 'importe_sin_igv' => 1000]);
        ContabResultado::forceCreate($res + ['empresa_id' => $a->id, 'cuenta_contable' => '627', 'importe_sin_igv' => 300]);
        ContabResultado::forceCreate($res + ['empresa_id' => $b->id, 'cuenta_contable' => '621', 'importe_sin_igv' => 900]);
        ContabResultado::forceCreate($res + ['empresa_id' => $b->id, 'cuenta_contable' => '63', 'importe_sin_igv' => 5000]);

        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');
        $r = $this->getJson('/api/recursos-humanos/resumen?anio=2026')->assertOk();
        $f = collect($r->json('cuadre.por_empresa'))->keyBy('empresa');
        $r->assertJsonPath('cuadre.periodo', '2026-11')->assertJsonPath('cuadre.con_diferencia', 1);
        $this->assertSame('Cuadra', $f['A SAC']['estado']);
        $this->assertSame('Diferencia', $f['B SAC']['estado']);
        $this->assertEquals(400, $f['B SAC']['diferencia']);
        $this->assertSame('Sin gasto de personal en contabilidad', $f['C SAC']['estado']);
        $this->assertNull($f['C SAC']['contabilidad']);
    }

    public function test_tesoreria_no_accede_al_resumen(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->getJson('/api/recursos-humanos/resumen')->assertForbidden();
    }
}

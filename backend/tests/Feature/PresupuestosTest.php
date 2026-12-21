<?php

namespace Tests\Feature;

use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\Presupuesto;
use App\Models\ReglaTributaria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Presupuestos: registro, ejecución frente a presupuesto y simulador de escenarios. */
class PresupuestosTest extends TestCase
{
    use RefreshDatabase;

    private function empresa(): Empresa
    {
        return Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
    }

    private function resultado(Empresa $e, string $clasificacion, float $importe, string $periodo = '2026-11', array $extra = []): void
    {
        ContabResultado::forceCreate($extra + ['empresa_id' => $e->id, 'periodo' => $periodo, 'cuenta_contable' => '70', 'concepto_contable' => 'x', 'clasificacion' => $clasificacion, 'importe_sin_igv' => $importe, 'estado' => 'Registrado']);
    }

    private function comoGerencia(): User
    {
        return tap(User::factory()->create(['role' => 'gerencia']), fn ($u) => $this->actingAs($u, 'api'));
    }

    public function test_registra_un_presupuesto_y_no_repite_empresa_y_periodo(): void
    {
        $e = $this->empresa();
        $this->comoGerencia();
        $d = ['empresa_id' => $e->id, 'periodo' => '2026-11', 'ingresos_presupuestados' => 100000];

        $this->postJson('/api/presupuestos', $d)->assertCreated();
        $this->postJson('/api/presupuestos', $d)->assertStatus(422)->assertJsonValidationErrors('periodo');
    }

    public function test_compara_presupuesto_con_lo_ejecutado_sin_asumir_ceros(): void
    {
        $e = $this->empresa();
        Presupuesto::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-11', 'ingresos_presupuestados' => 1000, 'costos_presupuestados' => 300, 'gastos_presupuestados' => 200, 'estado' => 'Registrado']);
        Presupuesto::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-10', 'ingresos_presupuestados' => 500, 'estado' => 'Registrado']);
        $this->resultado($e, 'Ingreso', 1200);
        $this->resultado($e, 'Costo directo', 400);
        $this->resultado($e, 'Gasto operativo', 200);
        $this->resultado($e, 'Ingreso', 9999, '2026-11', ['tipo_corte' => 'Proyección']);
        $this->comoGerencia();

        $m = collect($this->getJson('/api/presupuestos/ejecucion?anio=2026')->assertOk()->json('meses'))->keyBy('periodo');
        $this->assertCount(12, $m);
        $this->assertEquals(1200, $m['2026-11']['ingreso_real']);
        $this->assertEquals(600, $m['2026-11']['gasto_real']);
        $this->assertEquals(500, $m['2026-11']['gasto_presupuestado']);
        $this->assertEquals(0.2, $m['2026-11']['desviacion_gasto']);
        $this->assertNull($m['2026-10']['gasto_presupuestado']);
        $this->assertNull($m['2026-10']['ingreso_real']);
        $this->assertNull($m['2026-12']['ingreso_presupuestado']);
    }

    public function test_el_simulador_usa_el_ultimo_mes_y_la_regla_de_renta_validada(): void
    {
        $e = $this->empresa();
        $this->resultado($e, 'Ingreso', 1000);
        $this->resultado($e, 'Costo directo', 400);
        $this->resultado($e, 'Gasto operativo', 300);
        $this->comoGerencia();

        $sin = $this->getJson('/api/presupuestos/simular?ventas=10&prestamo=12000')->assertOk();
        $sin->assertJsonPath('periodo', '2026-11');
        $this->assertEquals(1100, collect($sin->json('filas'))->firstWhere('clave', 'ingresos')['escenario']);
        $this->assertNull(collect($sin->json('filas'))->firstWhere('clave', 'impuesto')['escenario']);
        $this->assertCount(2, $sin->json('avisos'));

        ReglaTributaria::forceCreate(['nombre' => 'Renta', 'aplica_a' => 'Renta anual', 'tasa' => 30, 'validacion_contador' => 'Validado', 'estado' => 'Registrado']);
        $con = $this->getJson('/api/presupuestos/simular?ventas=10&costos=0&tasa_prestamo=12&prestamo=12000')->assertOk();
        $f = collect($con->json('filas'))->keyBy('clave');
        $this->assertEquals(300, $f['utilidad_antes']['base']);
        $this->assertEquals(1100 - 440 - 300 - 120, $f['utilidad_antes']['escenario']);
        $this->assertEquals(round(240 * 0.3, 2), $f['impuesto']['escenario']);
        $this->assertCount(0, $con->json('avisos'));
    }

    public function test_sin_resultados_el_simulador_no_inventa_datos_y_tesoreria_no_accede(): void
    {
        $this->comoGerencia();
        $this->getJson('/api/presupuestos/simular')->assertOk()->assertJsonPath('sin_datos', true);

        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->getJson('/api/presupuestos/simular')->assertForbidden();
        $this->getJson('/api/presupuestos/ejecucion')->assertForbidden();
    }
}

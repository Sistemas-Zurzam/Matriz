<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\ReglaTributaria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Oportunidades, reglas, recomendaciones y simulador del planeamiento tributario. */
class PlaneamientoTributarioTest extends TestCase
{
    use RefreshDatabase;

    private function comoContabilidad(): User
    {
        return tap(User::factory()->create(['role' => 'contabilidad']), fn ($u) => $this->actingAs($u, 'api'));
    }

    private function regla(string $aplicaA, float $tasa, string $validacion = 'Validado', array $extra = []): ReglaTributaria
    {
        return ReglaTributaria::forceCreate($extra + ['nombre' => "Regla $aplicaA", 'aplica_a' => $aplicaA, 'tasa' => $tasa, 'validacion_contador' => $validacion, 'estado' => 'Registrado']);
    }

    public function test_contabilidad_registra_oportunidad_regla_y_recomendacion(): void
    {
        $e = Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'LIVEX SAC']);
        $this->comoContabilidad();

        $this->postJson('/api/oportunidades-tributarias', ['empresa_id' => $e->id, 'situacion' => 'Gastos sin comprobante', 'riesgo' => 'Bajo', 'ahorro_estimado' => 9500, 'validacion_contador' => 'Pendiente', 'aprobacion_gerencial' => 'Pendiente'])->assertCreated();
        $this->postJson('/api/reglas-tributarias', ['nombre' => 'IGV', 'aplica_a' => 'IGV', 'tasa' => 18, 'validacion_contador' => 'Pendiente'])->assertCreated();
        $this->postJson('/api/recomendaciones-tributarias', ['titulo' => 'Revisar detracciones', 'prioridad' => 'Alta', 'estado_recomendacion' => 'Pendiente'])->assertCreated();
        $this->postJson('/api/reglas-tributarias', ['nombre' => 'X', 'aplica_a' => 'Otro', 'validacion_contador' => 'Pendiente'])->assertStatus(422);
        $this->getJson('/api/oportunidades-tributarias')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_el_simulador_usa_solo_reglas_validadas_y_avisa_las_que_faltan(): void
    {
        $this->comoContabilidad();
        $this->regla('IGV', 10);
        $this->regla('Pago a cuenta de renta', 2, 'Pendiente');
        $this->regla('Renta anual', 30);

        $this->getJson('/api/tributario/simular?ingresos=1000&costos=400')->assertOk()
            ->assertJsonPath('utilidad', 600)
            ->assertJsonPath('faltan', ['Pago a cuenta de renta'])
            ->assertJsonPath('lineas.0.monto', 60)
            ->assertJsonPath('lineas.1.monto', 180)
            ->assertJsonPath('total', 240);
    }

    public function test_una_regla_vencida_no_se_usa_y_tesoreria_no_accede(): void
    {
        $this->comoContabilidad();
        $this->regla('IGV', 18, 'Validado', ['vigente_hasta' => '2020-12-31']);
        $this->getJson('/api/tributario/simular?ingresos=100&costos=0')->assertOk()->assertJsonCount(3, 'faltan');

        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->getJson('/api/tributario/simular?ingresos=100&costos=0')->assertForbidden();
        $this->getJson('/api/reglas-tributarias')->assertForbidden();
    }
}

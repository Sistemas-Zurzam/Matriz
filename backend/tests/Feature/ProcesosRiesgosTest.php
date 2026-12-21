<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Riesgo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Procesos y riesgos: catálogo, matriz de riesgos y mapa de calor. */
class ProcesosRiesgosTest extends TestCase
{
    use RefreshDatabase;

    private function empresa(): Empresa
    {
        return Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
    }

    private function riesgo(Empresa $e, int $p, int $i, array $extra = []): Riesgo
    {
        return Riesgo::forceCreate($extra + ['empresa_id' => $e->id, 'riesgo_identificado' => "R $p-$i", 'categoria' => 'Legal', 'probabilidad_riesgo' => $p, 'impacto_riesgo' => $i, 'estado_riesgo' => 'Abierto', 'validacion_cumplimiento' => 'Pendiente', 'estado' => 'Registrado']);
    }

    private function comoGerencia(): User
    {
        return tap(User::factory()->create(['role' => 'gerencia']), fn ($u) => $this->actingAs($u, 'api'));
    }

    public function test_el_nivel_del_riesgo_es_probabilidad_por_impacto(): void
    {
        $this->assertSame('Crítico', Riesgo::nivelDe(3, 5));
        $this->assertSame('Alto', Riesgo::nivelDe(3, 3));
        $this->assertSame('Medio', Riesgo::nivelDe(1, 5));
        $this->assertSame('Bajo', Riesgo::nivelDe(2, 2));
    }

    public function test_registra_un_riesgo_y_un_proceso_con_validaciones(): void
    {
        $e = $this->empresa();
        $this->comoGerencia();

        $d = ['empresa_id' => $e->id, 'riesgo_identificado' => 'Fuga de caja', 'categoria' => 'Financiero', 'probabilidad_riesgo' => 4, 'impacto_riesgo' => 5, 'estado_riesgo' => 'Abierto', 'validacion_cumplimiento' => 'Pendiente'];
        $this->postJson('/api/riesgos', $d)->assertCreated()->assertJsonPath('nivel_riesgo', 'Crítico');
        $this->postJson('/api/riesgos', ['probabilidad_riesgo' => 6] + $d)->assertStatus(422)->assertJsonValidationErrors('probabilidad_riesgo');

        $p = ['empresa_id' => $e->id, 'departamento' => 'Finanzas', 'proceso' => 'Cierre mensual'];
        $this->postJson('/api/procesos', $p)->assertCreated();
        $this->postJson('/api/procesos', $p)->assertStatus(422)->assertJsonValidationErrors('proceso');
    }

    public function test_el_mapa_de_calor_agrupa_por_celda_y_no_cuenta_los_mitigados(): void
    {
        $e = $this->empresa();
        $this->riesgo($e, 4, 5);
        $this->riesgo($e, 4, 5, ['riesgo_identificado' => 'Otro']);
        $this->riesgo($e, 2, 2);
        $this->riesgo($e, 5, 5, ['estado_riesgo' => 'Mitigado']);
        $this->comoGerencia();

        $r = $this->getJson('/api/procesos/matriz')->assertOk();
        $r->assertJsonPath('abiertos', 3)->assertJsonPath('niveles.Crítico', 2)->assertJsonPath('niveles.Bajo', 1)->assertJsonPath('sin_verificar', 3)->assertJsonCount(2, 'celdas');
        $celda = collect($r->json('celdas'))->first(fn ($c) => $c['probabilidad'] === 4 && $c['impacto'] === 5);
        $this->assertSame(2, $celda['cantidad']);
        $this->assertCount(2, $celda['riesgos']);
    }

    public function test_solo_quien_puede_ver_riesgos_accede_a_la_matriz(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->getJson('/api/procesos/matriz')->assertForbidden();
    }
}

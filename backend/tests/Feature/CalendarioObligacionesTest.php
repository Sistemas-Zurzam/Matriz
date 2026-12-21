<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\ExpedienteLegal;
use App\Models\RhObligacion;
use App\Models\Riesgo;
use App\Models\Tributo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Calendario corporativo de obligaciones: consolida los vencimientos de cada área según lo que el perfil puede ver. */
class CalendarioObligacionesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-17');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function empresa(): Empresa
    {
        return Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'LIVEX SAC']);
    }

    private function sembrar(Empresa $e): void
    {
        Tributo::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-11', 'tributo' => 'IGV', 'estado_declaracion' => 'Pendiente', 'determinado' => 2000, 'pagado' => 0, 'fecha_vencimiento' => '2026-12-12', 'estado' => 'Registrado']);
        Tributo::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-10', 'tributo' => 'IGV', 'estado_declaracion' => 'Presentada', 'determinado' => 1, 'pagado' => 1, 'fecha_vencimiento' => '2026-11-12', 'estado' => 'Registrado']);
        RhObligacion::forceCreate(['empresa_id' => $e->id, 'categoria' => 'CTS', 'caso' => 'CTS nov', 'vencimiento' => '2026-12-20', 'estado' => 'Registrado']);
        ExpedienteLegal::forceCreate(['codigo_expediente' => 'EXP-1', 'empresa_id' => $e->id, 'tipo_caso' => 'Demanda', 'estado_expediente' => 'Abierto', 'probabilidad' => 'Por evaluar', 'plazo' => '2027-02-20', 'estado' => 'Registrado']);
        Riesgo::forceCreate(['empresa_id' => $e->id, 'riesgo_identificado' => 'Fuga', 'categoria' => 'Financiero', 'probabilidad_riesgo' => 3, 'impacto_riesgo' => 3, 'estado_riesgo' => 'Mitigado', 'validacion_cumplimiento' => 'Pendiente', 'fecha_limite' => '2026-12-18', 'estado' => 'Registrado']);
    }

    public function test_consolida_tributos_laborales_y_legales_sin_incluir_lo_ya_atendido(): void
    {
        $this->sembrar($this->empresa());
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $r = $this->getJson('/api/calendario/obligaciones?mostrar=todos')->assertOk();
        $r->assertJsonPath('total', 3)->assertJsonPath('totales.vencidas.cantidad', 1)->assertJsonPath('totales.vencidas.importe', 2000)
            ->assertJsonPath('totales.siete_dias.cantidad', 1)->assertJsonPath('totales.siete_dias.importe', 0)->assertJsonPath('totales.total', 3);
        $this->assertSame(['Tributo', 'Obligación laboral', 'Plazo legal'], collect($r->json('data'))->pluck('tipo')->all());
        $this->assertTrue($r->json('data.0.escalado'));
        $this->assertSame('Vence en 7 días', $r->json('data.1.alerta'));
        $this->assertNull($r->json('data.1.importe'));
        $this->assertSame('Programado', $r->json('data.2.alerta'));
    }

    public function test_los_filtros_alerta_vencidos_y_tipo(): void
    {
        $this->sembrar($this->empresa());
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $this->getJson('/api/calendario/obligaciones')->assertJsonPath('total', 2);
        $this->getJson('/api/calendario/obligaciones?mostrar=vencidos')->assertJsonPath('total', 1)->assertJsonPath('data.0.tipo', 'Tributo');
        $this->getJson('/api/calendario/obligaciones?mostrar=todos&tipo=Plazo legal')->assertJsonPath('total', 1);
        $this->getJson('/api/calendario/obligaciones?tipo=Otro')->assertStatus(422);
    }

    public function test_cada_perfil_ve_solo_los_tipos_de_sus_areas(): void
    {
        $this->sembrar($this->empresa());
        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');

        $r = $this->getJson('/api/calendario/obligaciones?mostrar=todos')->assertOk();
        $this->assertSame(['Obligación laboral'], $r->json('tipos'));
    }

    public function test_el_listado_se_pagina_de_a_15(): void
    {
        $e = $this->empresa();
        foreach (range(1, 20) as $i) {
            RhObligacion::forceCreate(['empresa_id' => $e->id, 'categoria' => 'CTS', 'caso' => "C$i", 'vencimiento' => '2026-12-20', 'estado' => 'Registrado']);
        }
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $this->getJson('/api/calendario/obligaciones?mostrar=todos')->assertJsonCount(15, 'data')->assertJsonPath('last_page', 2)->assertJsonPath('total', 20);
        $this->getJson('/api/calendario/obligaciones?mostrar=todos&pagina=2')->assertJsonCount(5, 'data');
    }
}

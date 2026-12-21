<?php

namespace Tests\Feature;

use App\Models\Banco;
use App\Models\Dotacion;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use RefreshDatabase;

    private function datos(): void
    {
        $e = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
        Banco::forceCreate(['empresa_id' => $e->id, 'fecha_corte' => '2026-12-16', 'banco' => 'BCP', 'saldo_extracto' => 1000, 'fondos_restringidos' => 100]);
        Banco::forceCreate(['empresa_id' => $e->id, 'fecha_corte' => '2026-12-16', 'banco' => 'BBVA', 'saldo_extracto' => 500]);   // sin restringidos: no se asume 0
        Dotacion::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-12', 'area_id' => $this->area('Ventas'), 'modalidad' => 'Planilla', 'personas' => 3, 'remuneracion' => 3000, 'aportes' => 300, 'provision' => 400, 'otros' => 100]);
        Dotacion::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-12', 'area_id' => $this->area('Admin'), 'modalidad' => 'Planilla', 'personas' => 2, 'remuneracion' => 2000]);
    }

    public function test_gerencia_ve_todo_y_lo_incompleto_no_se_suma_como_cero(): void
    {
        $this->datos();
        $r = $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api')->getJson('/api/panel')->assertOk();
        $r->assertJsonPath('liquidez.monto', 900)->assertJsonPath('liquidez.incompletos', 1)
            ->assertJsonPath('costo_laboral.monto', 3800)->assertJsonPath('costo_laboral.personas', 5)->assertJsonPath('costo_laboral.incompletos', 1);
        $this->assertCount(5, $r->json('pendientes'));
    }

    public function test_cada_rol_ve_solo_lo_suyo(): void
    {
        $this->datos();
        $t = $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api')->getJson('/api/panel')->assertOk();
        $this->assertNotNull($t->json('liquidez'));
        $this->assertNull($t->json('costo_laboral'));
        $this->assertSame([], $t->json('pendientes'));
        $h = $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api')->getJson('/api/panel')->assertOk();
        $this->assertNull($h->json('liquidez'));
        $this->assertNotNull($h->json('costo_laboral'));
    }

    public function test_panel_con_desglose_y_con_saldos_diarios_pendientes_no_falla(): void
    {
        $e = \App\Models\Empresa::forceCreate(['ruc' => '20100000777', 'razon_social' => 'Desglose SA']);
        $c = \App\Models\Cuenta::forceCreate(['empresa_id' => $e->id, 'nombre' => 'BCP', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco', 'activa' => true]);
        \App\Models\SaldoDiario::forceCreate(['empresa_id' => $e->id, 'cuenta_id' => $c->id, 'fecha' => '2026-12-01', 'saldo_cierre' => 100]);
        \App\Models\Deuda::forceCreate(['empresa_id' => $e->id, 'acreedor' => 'Banco X', 'capital_pendiente' => 500]);
        $d = $this->actingAs(\App\Models\User::factory()->create(['role' => 'gerencia']), 'api')->getJson('/api/panel')->assertOk()->json();
        $this->assertSame('Desglose SA', $d['deuda']['desglose'][0]['empresa']);
        $this->assertSame('Banco X', $d['deuda']['desglose'][0]['items'][0]['texto']);
        $this->assertArrayHasKey('plan_accion', $d);
    }
}

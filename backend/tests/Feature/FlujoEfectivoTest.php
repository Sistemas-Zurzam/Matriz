<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Flujo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Flujo de efectivo mensual: operación, financiamiento y movimientos entre empresas del grupo. */
class FlujoEfectivoTest extends TestCase
{
    use RefreshDatabase;

    private function mov(Empresa $e, string $es, string $cat, float $importe, bool $vinc = false, string $periodo = '2026-03', string $estado = 'Validado'): void
    {
        (new Flujo)->forceFill(['empresa_id' => $e->id, 'periodo' => $periodo, 'tipo_corte' => 'Cierre real', 'entrada_salida' => $es, 'categoria' => $cat, 'vinculada' => $vinc, 'importe' => $importe, 'estado' => $estado])->save();
    }

    public function test_separa_operacion_financiamiento_y_grupo_y_avisa_si_no_cuadra(): void
    {
        $a = Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'LIVEX SAC']);
        $b = Empresa::forceCreate(['ruc' => '20100000002', 'razon_social' => 'TEXAJO SAC']);
        $this->mov($a, 'Entrada', 'Ventas', 1000);
        $this->mov($a, 'Salida', 'Planilla', 300);
        $this->mov($a, 'Entrada', 'Préstamos', 500);
        $this->mov($a, 'Salida', 'Préstamos', 100);
        $this->mov($a, 'Salida', 'Proveedores', 400, true);
        $this->mov($b, 'Entrada', 'Ventas', 350, true, estado: 'Registrado');
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $r = $this->getJson('/api/contabilidad/flujo-efectivo?anio=2026')->assertOk();
        $this->assertEquals(700, $r->json('operacion.neto.2'));
        $this->assertEquals(400, $r->json('financiamiento.neto.2'));
        $this->assertEquals(-50, $r->json('grupo.neto.2'));
        $this->assertEquals(1050, $r->json('variacion.2'));
        $this->assertSame('Preliminar', $r->json('estados.2'));
        $this->assertSame('Sin datos', $r->json('estados.0'));
        $this->assertStringContainsString('Mar:', $r->json('avisos.0'));

        $solo = $this->getJson('/api/contabilidad/flujo-efectivo?anio=2026&empresa_id='.$a->id)->assertOk();
        $this->assertEquals(-400, $solo->json('grupo.neto.2'));
        $this->assertSame([], $solo->json('avisos'));
    }

    public function test_exige_permiso_y_respeta_el_alcance(): void
    {
        $a = Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'LIVEX SAC']);
        $b = Empresa::forceCreate(['ruc' => '20100000002', 'razon_social' => 'TEXAJO SAC']);
        $this->mov($a, 'Entrada', 'Ventas', 100);
        $this->mov($b, 'Entrada', 'Ventas', 70);
        $this->actingAs(User::factory()->create(['role' => 'contabilidad']), 'api')->getJson('/api/contabilidad/flujo-efectivo?anio=2026')->assertForbidden();

        $t = User::factory()->create(['role' => 'tesoreria']);
        $t->empresasAsignadas()->attach($a->id);
        $r = $this->actingAs($t, 'api')->getJson('/api/contabilidad/flujo-efectivo?anio=2026')->assertOk();
        $this->assertEquals(100, $r->json('operacion.total'));
        $this->getJson("/api/contabilidad/flujo-efectivo?anio=2026&empresa_id={$b->id}")->assertForbidden();
        $this->getJson('/api/contabilidad/flujo-efectivo')->assertUnprocessable();
    }
}

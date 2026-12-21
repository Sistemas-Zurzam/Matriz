<?php

namespace Tests\Feature;

use App\Models\CotizacionVinculada;
use App\Models\Empresa;
use App\Models\OperacionVinculada;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Operaciones vinculadas: registro, hallazgos y cotización externa. */
class VinculadasTest extends TestCase
{
    use RefreshDatabase;

    private function empresas(): array
    {
        return [Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'OUTSOURCING']), Empresa::forceCreate(['ruc' => '20100000002', 'razon_social' => 'LIVEX'])];
    }

    private function operacion(array $e, array $datos = []): OperacionVinculada
    {
        return OperacionVinculada::forceCreate($datos + ['periodo' => '2026-11', 'empresa_origen_id' => $e[0]->id, 'empresa_destino_id' => $e[1]->id, 'tipo' => 'Servicio', 'servicio' => 'Soporte', 'base_imponible' => 1000, 'estado_pago' => 'Pendiente', 'estado' => 'Registrado']);
    }

    private function comoContabilidad(): User
    {
        return tap(User::factory()->create(['role' => 'contabilidad']), fn ($u) => $this->actingAs($u, 'api'));
    }

    public function test_registra_una_operacion_con_total_y_margen_solo_si_estan_los_datos(): void
    {
        $e = $this->empresas();
        $this->comoContabilidad();
        $d = ['periodo' => '2026-11', 'empresa_origen_id' => $e[0]->id, 'empresa_destino_id' => $e[1]->id, 'tipo' => 'Servicio', 'servicio' => 'Soporte', 'base_imponible' => 1000, 'estado_pago' => 'Pendiente'];

        $this->postJson('/api/operaciones-vinculadas', $d)->assertCreated()->assertJsonPath('total', null)->assertJsonPath('margen', null);
        $this->postJson('/api/operaciones-vinculadas', $d + ['igv' => 180, 'costo_real' => 700])->assertCreated()->assertJsonPath('total', '1180.00')->assertJsonPath('margen', '300.00');
        $this->postJson('/api/operaciones-vinculadas', ['empresa_destino_id' => $e[0]->id] + $d)->assertStatus(422)->assertJsonValidationErrors('empresa_destino_id');
    }

    public function test_el_resumen_detecta_hallazgos_y_no_asume_costos(): void
    {
        $e = $this->empresas();
        $this->operacion($e, ['costo_real' => 1200, 'contrato' => 'C-1', 'sustento_servicio' => 'Informe', 'comprobante' => 'F001-1', 'importe_registrado_receptora' => 900, 'igv' => 180]);
        $this->operacion($e, ['servicio' => 'Legal']);
        $this->comoContabilidad();

        $r = $this->getJson('/api/vinculadas/resumen?anio=2026')->assertOk();
        $r->assertJsonPath('totales.facturado', 2000)->assertJsonPath('totales.sin_contrato', 1)->assertJsonPath('totales.sin_evidencia', 1)
            ->assertJsonPath('totales.diferencias', 100)->assertJsonPath('totales.pendiente', 1180)->assertJsonCount(2, 'grupos');
        $soporte = collect($r->json('grupos'))->firstWhere('servicio', 'Soporte');
        $legal = collect($r->json('grupos'))->firstWhere('servicio', 'Legal');
        $this->assertSame(['diferencia entre empresas', 'se factura bajo el costo'], $soporte['hallazgos']);
        $this->assertSame(-200.0, (float) $soporte['margen']);
        $this->assertNull($legal['margen']);
        $this->assertSame(1, $legal['sin_costo']);
    }

    public function test_cotizacion_externa_se_guarda_y_se_quita_y_tesoreria_no_accede(): void
    {
        $e = $this->empresas();
        $this->operacion($e);
        $this->comoContabilidad();
        $c = ['empresa_origen_id' => $e[0]->id, 'empresa_destino_id' => $e[1]->id, 'servicio' => 'Soporte'];

        $this->putJson('/api/vinculadas/cotizacion', $c + ['monto' => 800])->assertOk();
        $this->assertEquals(800, CotizacionVinculada::first()->monto);
        $this->assertEquals(800, $this->getJson('/api/vinculadas/resumen?anio=2026')->json('grupos.0.cotizacion'));
        $this->putJson('/api/vinculadas/cotizacion', $c + ['monto' => null])->assertOk();
        $this->assertSame(0, CotizacionVinculada::count());

        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->getJson('/api/vinculadas/resumen')->assertForbidden();
        $this->putJson('/api/vinculadas/cotizacion', $c + ['monto' => 5])->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\ContabBalance;
use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cierre contable mensual: condiciones, bloqueo de altas y ediciones, y reapertura con motivo. */
class CierreMensualTest extends TestCase
{
    use RefreshDatabase;

    private function datos(Empresa $e, string $estado = 'Validado', float $patrimonio = 600): void
    {
        (new ContabResultado)->forceFill(['empresa_id' => $e->id, 'periodo' => '2026-11', 'tipo_corte' => 'Cierre real', 'cuenta_contable' => '70', 'concepto_contable' => 'Ventas', 'clasificacion' => 'Ingreso', 'importe_sin_igv' => 100, 'estado' => $estado])->save();
        foreach ([['Activo', 1000], ['Pasivo', 400], ['Patrimonio', $patrimonio]] as [$g, $i]) {
            (new ContabBalance)->forceFill(['empresa_id' => $e->id, 'fecha_corte' => '2026-11-30', 'cuenta_contable' => '10', 'concepto_contable' => 'x', 'grupo_contable' => $g, 'importe_saldo' => $i, 'estado' => 'Validado'])->save();
        }
    }

    private function empresa(): Empresa
    {
        return Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
    }

    public function test_no_cierra_si_faltan_condiciones(): void
    {
        $e = $this->empresa();
        $this->datos($e, 'Registrado', 500);
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $r = $this->getJson('/api/contabilidad/cierres?periodo=2026-11')->assertOk();
        $this->assertFalse($r->json('empresas.0.puede_cerrar'));
        $this->postJson('/api/contabilidad/cierres', ['empresa_id' => $e->id, 'periodo' => '2026-11'])->assertStatus(409);
    }

    public function test_cierra_bloquea_altas_y_reabre_con_motivo(): void
    {
        $e = $this->empresa();
        $this->datos($e);
        $g = User::factory()->create(['role' => 'gerencia']);
        $this->actingAs($g, 'api');
        $this->postJson('/api/contabilidad/cierres', ['empresa_id' => $e->id, 'periodo' => '2026-11'])->assertOk();
        $this->assertSame('Cerrado', ContabResultado::first()->estado);
        $this->assertSame(3, ContabBalance::where('estado', 'Cerrado')->count());

        $nuevo = ['empresa_id' => $e->id, 'periodo' => '2026-11', 'tipo_corte' => 'Cierre real', 'cuenta_contable' => '60', 'concepto_contable' => 'Compras', 'clasificacion' => 'Costo directo', 'importe_sin_igv' => 10];
        $this->postJson('/api/contab-resultados', $nuevo)->assertStatus(409);
        $this->postJson('/api/contab-resultados', ['periodo' => '2026-10'] + $nuevo)->assertCreated();
        $this->postJson('/api/contabilidad/cierres', ['empresa_id' => $e->id, 'periodo' => '2026-11'])->assertStatus(409);

        $this->postJson('/api/contabilidad/cierres/reabrir', ['empresa_id' => $e->id, 'periodo' => '2026-11', 'motivo' => 'corto'])->assertUnprocessable();
        $this->postJson('/api/contabilidad/cierres/reabrir', ['empresa_id' => $e->id, 'periodo' => '2026-11', 'motivo' => 'Ajuste por factura omitida'])->assertOk();
        $this->assertSame('Validado', ContabResultado::where('periodo', '2026-11')->first()->estado);
        $this->assertTrue(Auditoria::where('accion', 'reapertura_contable')->exists());
        $this->postJson('/api/contab-resultados', $nuevo)->assertCreated();
    }

    public function test_solo_gerencia_reabre_y_quien_no_valida_no_cierra(): void
    {
        $e = $this->empresa();
        $this->datos($e);
        $this->actingAs(User::factory()->create(['role' => 'contabilidad']), 'api');
        $this->postJson('/api/contabilidad/cierres', ['empresa_id' => $e->id, 'periodo' => '2026-11'])->assertForbidden();
        $this->postJson('/api/contabilidad/cierres/reabrir', ['empresa_id' => $e->id, 'periodo' => '2026-11', 'motivo' => 'Motivo suficientemente largo'])->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\Tributo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Planeamiento tributario: registro de obligaciones y resumen de la carga tributaria. */
class TributarioTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function empresa(string $ruc = '20100000001', string $nombre = 'LIVEX SAC'): Empresa
    {
        return Empresa::forceCreate(['ruc' => $ruc, 'razon_social' => $nombre, 'regimen_tributario' => 'Régimen General']);
    }

    private function tributo(Empresa $e, array $datos = []): Tributo
    {
        return Tributo::forceCreate($datos + ['empresa_id' => $e->id, 'periodo' => '2026-10', 'tributo' => 'IGV', 'estado_declaracion' => 'Presentada', 'determinado' => 1000, 'pagado' => 1000, 'estado' => 'Registrado']);
    }

    private function comoContabilidad(): User
    {
        return tap(User::factory()->create(['role' => 'contabilidad']), fn ($u) => $this->actingAs($u, 'api'));
    }

    public function test_contabilidad_registra_una_obligacion_y_ve_el_saldo_por_pagar(): void
    {
        $e = $this->empresa();
        $this->comoContabilidad();

        $this->postJson('/api/tributos', ['empresa_id' => $e->id, 'periodo' => '2026-10', 'tributo' => 'IGV', 'estado_declaracion' => 'Pendiente', 'determinado' => 5000, 'credito_fiscal' => 800, 'pagado' => 1200, 'fecha_vencimiento' => '2026-11-14'])
            ->assertCreated()->assertJsonPath('saldo_por_pagar', '3000.00');
        $this->getJson('/api/tributos')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_valida_el_tributo_y_los_importes(): void
    {
        $e = $this->empresa();
        $this->comoContabilidad();

        $this->postJson('/api/tributos', ['empresa_id' => $e->id, 'periodo' => '2026-10', 'tributo' => 'Impuesto inventado', 'estado_declaracion' => 'Pendiente', 'determinado' => -5, 'pagado' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['tributo', 'determinado']);
    }

    public function test_tesoreria_no_ve_los_tributos_ni_su_resumen(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->getJson('/api/tributos')->assertForbidden();
        $this->getJson('/api/tributario/resumen')->assertForbidden();
    }

    public function test_el_resumen_suma_por_empresa_y_calcula_la_carga_sobre_ingresos(): void
    {
        Carbon::setTestNow('2026-12-17');
        $e = $this->empresa();
        $this->tributo($e, ['tributo' => 'IGV', 'periodo' => '2026-10', 'determinado' => 1800, 'pagado' => 1800]);
        $this->tributo($e, ['tributo' => 'Renta — pago a cuenta', 'periodo' => '2026-10', 'determinado' => 200, 'pagado' => 100, 'multas_intereses' => 15]);
        $this->tributo($e, ['tributo' => 'IGV', 'periodo' => '2025-12', 'determinado' => 99999, 'pagado' => 0]);
        ContabResultado::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-10', 'cuenta_contable' => '70', 'concepto_contable' => 'Ventas', 'clasificacion' => 'Ingreso', 'importe_sin_igv' => 20000, 'estado' => 'Validado']);
        $this->comoContabilidad();

        $r = $this->getJson('/api/tributario/resumen?anio=2026')->assertOk();
        $fila = $r->json('filas.0');
        $this->assertSame(1800.0, (float) $fila['igv']);
        $this->assertSame(200.0, (float) $fila['renta']);
        $this->assertSame(2000.0, (float) $fila['determinado']);
        $this->assertSame(1900.0, (float) $fila['pagado']);
        $this->assertSame(100.0, (float) $fila['saldo']);
        $this->assertSame(15.0, (float) $fila['multas']);
        $this->assertSame(0.1, (float) $fila['carga']);
        $r->assertJsonPath('estado', 'Preliminar')->assertJsonPath('totales.determinado', 2000);
    }

    public function test_los_vencimientos_listan_lo_pendiente_vencido_o_proximo(): void
    {
        Carbon::setTestNow('2026-12-17');
        $e = $this->empresa();
        $this->tributo($e, ['estado_declaracion' => 'Pendiente', 'fecha_vencimiento' => '2026-12-10', 'determinado' => 500, 'pagado' => 0]);
        $this->tributo($e, ['periodo' => '2026-11', 'estado_declaracion' => 'Pendiente', 'fecha_vencimiento' => '2027-01-14', 'determinado' => 700, 'pagado' => 0]);
        $this->tributo($e, ['periodo' => '2026-09', 'estado_declaracion' => 'Pendiente', 'fecha_vencimiento' => '2027-06-30', 'determinado' => 300, 'pagado' => 0]);
        $this->tributo($e, ['periodo' => '2026-08', 'estado_declaracion' => 'Presentada', 'fecha_vencimiento' => '2026-12-01']);
        $this->comoContabilidad();

        $r = $this->getJson('/api/tributario/resumen?anio=2026')->assertOk();
        $this->assertCount(2, $r->json('vencimientos'));
        $this->assertSame(-7, $r->json('vencimientos.0.dias'));
        $this->assertSame(1, $r->json('filas.0.vencidas'));
    }

    public function test_respeta_las_empresas_asignadas_y_los_gastos_sin_sustento_son_informativos(): void
    {
        $propia = $this->empresa();
        $ajena = $this->empresa('20100000002', 'TEXAJO SAC');
        $this->tributo($propia);
        $this->tributo($ajena, ['determinado' => 777]);
        ContabResultado::forceCreate(['empresa_id' => $propia->id, 'periodo' => '2026-10', 'cuenta_contable' => '63', 'concepto_contable' => 'Servicios', 'clasificacion' => 'Gasto operativo', 'importe_sin_igv' => 400, 'estado' => 'Registrado']);
        ContabResultado::forceCreate(['empresa_id' => $propia->id, 'periodo' => '2026-10', 'cuenta_contable' => '63', 'concepto_contable' => 'Con sustento', 'clasificacion' => 'Gasto operativo', 'importe_sin_igv' => 100, 'sustento' => 'F001-1', 'estado' => 'Registrado']);
        $u = $this->comoContabilidad();
        $u->empresasAsignadas()->attach($propia->id);

        $r = $this->getJson('/api/tributario/resumen?anio=2026')->assertOk();
        $this->assertCount(1, $r->json('filas'));
        $this->assertSame(['registros' => 1, 'importe' => 400], $r->json('sin_sustento'));
        $this->getJson("/api/tributario/resumen?anio=2026&empresa_id={$ajena->id}")->assertForbidden();
    }
}

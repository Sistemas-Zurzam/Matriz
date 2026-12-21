<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Banco;
use App\Models\CobroPago;
use App\Models\ContabBalance;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Cruce del balance contable con Bancos y caja y Por cobrar y pagar. */
class CrucesTesoreriaTest extends TestCase
{
    use RefreshDatabase;

    private function balance(Empresa $e, string $cuenta, string $grupo, float $importe, bool $vinc = false): void
    {
        (new ContabBalance)->forceFill(['empresa_id' => $e->id, 'fecha_corte' => '2026-11-30', 'cuenta_contable' => $cuenta, 'concepto_contable' => 'x', 'grupo_contable' => $grupo, 'vinculada' => $vinc, 'importe_saldo' => $importe, 'estado' => 'Validado'])->save();
    }

    private function empresa(): Empresa
    {
        return Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
    }

    private function cruce(array $r, string $clave): array
    {
        return collect($r['empresas'][0]['cruces'])->firstWhere('clave', $clave);
    }

    public function test_compara_efectivo_y_cuentas_por_cobrar_con_tesoreria(): void
    {
        $e = $this->empresa();
        $this->balance($e, '10', 'Activo', 1000);
        $this->balance($e, '12', 'Activo', 500);
        $this->balance($e, '13', 'Activo', 200, true);
        $this->balance($e, '42', 'Pasivo', 300);
        (new Banco)->forceFill(['empresa_id' => $e->id, 'fecha_corte' => '2026-11-30', 'banco' => 'BCP', 'saldo_libros' => 1000.5, 'estado' => 'Validado'])->save();
        foreach ([['Cobrar', false, 450], ['Pagar', false, 300]] as [$tipo, $vinc, $saldo]) {
            (new CobroPago)->forceFill(['empresa_id' => $e->id, 'tipo' => $tipo, 'contraparte' => 'X', 'documento' => 'F1', 'vinculada' => $vinc, 'saldo' => $saldo, 'estado' => 'Validado'])->save();
        }
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $r = $this->getJson('/api/contabilidad/cruces')->assertOk()->json();

        $this->assertSame('Coincide', $this->cruce($r, 'efectivo')['estado']);          // diferencia de 0.50, dentro de la tolerancia
        $c = $this->cruce($r, 'cxc_terceros');
        $this->assertSame('Difiere', $c['estado']);
        $this->assertEquals(50, $c['diferencia']);
        $this->assertSame('Coincide', $this->cruce($r, 'cxp_terceros')['estado']);
        $this->assertSame('Falta dato de Tesorería', $this->cruce($r, 'cxc_vinculadas')['estado']);
        $this->assertSame('Sin datos', $this->cruce($r, 'deuda')['estado']);
    }

    public function test_abre_una_sola_alerta_por_cruce_que_difiere(): void
    {
        $e = $this->empresa();
        $this->balance($e, '12', 'Activo', 500);
        (new CobroPago)->forceFill(['empresa_id' => $e->id, 'tipo' => 'Cobrar', 'contraparte' => 'X', 'documento' => 'F1', 'vinculada' => false, 'saldo' => 450, 'estado' => 'Validado'])->save();
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $cuerpo = ['empresa_id' => $e->id, 'fecha' => '2026-11-30', 'cruce' => 'cxc_terceros'];
        $this->postJson('/api/contabilidad/cruces/alerta', $cuerpo)->assertCreated();
        $this->postJson('/api/contabilidad/cruces/alerta', $cuerpo)->assertCreated();
        $this->assertSame(1, Alerta::where('tipo', 'CRZ')->count());
        $this->postJson('/api/contabilidad/cruces/alerta', ['cruce' => 'efectivo'] + $cuerpo)->assertStatus(422);
    }

    public function test_contabilidad_no_recibe_datos_de_tesoreria(): void
    {
        $e = $this->empresa();
        $this->balance($e, '12', 'Activo', 500);
        (new CobroPago)->forceFill(['empresa_id' => $e->id, 'tipo' => 'Cobrar', 'contraparte' => 'X', 'documento' => 'F1', 'vinculada' => false, 'saldo' => 450, 'estado' => 'Validado'])->save();
        $conta = User::factory()->create(['role' => 'contabilidad']);
        $this->actingAs($conta, 'api');
        $r = $this->getJson('/api/contabilidad/cruces')->assertOk();
        $this->assertTrue($r->json('sin_acceso'));
        $this->assertSame([], $r->json('empresas'));
    }
}

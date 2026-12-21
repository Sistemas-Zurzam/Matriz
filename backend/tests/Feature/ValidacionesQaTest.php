<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\ItemCatalogo;
use App\Models\User;
use App\Registros\Reglas\RucValido;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Validaciones que pidió QA: sin fechas futuras ni registros duplicados, y mensajes claros. */
class ValidacionesQaTest extends TestCase
{
    use RefreshDatabase;

    private function empresa(): Empresa
    {
        return Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
    }

    public function test_no_acepta_fechas_futuras_en_empresas(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $base = ['ruc' => '20555555513', 'razon_social' => 'NUEVA SAC'];

        $this->postJson('/api/empresas', $base + ['fecha_constitucion' => now()->addYear()->toDateString()])->assertStatus(422)->assertJsonValidationErrors('fecha_constitucion')
            ->assertJsonPath('errors.fecha_constitucion.0', 'Fecha de constitución no puede ser una fecha futura.');
        $this->postJson('/api/empresas', $base + ['fecha_constitucion' => now()->toDateString()])->assertCreated();
    }

    public function test_no_acepta_un_saldo_con_fecha_futura(): void
    {
        $e = $this->empresa();
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $cuenta = $this->postJson('/api/cuentas', ['empresa_id' => $e->id, 'nombre' => 'BBVA', 'banco' => 'BBVA', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco'])->assertCreated()->json('id');

        $this->postJson('/api/saldos-diarios', ['empresa_id' => $e->id, 'cuenta_id' => $cuenta, 'fecha' => now()->addYears(4)->toDateString(), 'saldo_cierre' => 100])
            ->assertStatus(422)->assertJsonValidationErrors('fecha');
        $this->postJson('/api/saldos-diarios', ['empresa_id' => $e->id, 'cuenta_id' => $cuenta, 'fecha' => now()->toDateString(), 'saldo_cierre' => 100])->assertCreated();
    }

    public function test_no_acepta_dotacion_duplicada(): void
    {
        $e = $this->empresa();
        $area = ItemCatalogo::forceCreate(['tipo' => 'departamento', 'nombre' => 'Ventas']);
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $d = ['empresa_id' => $e->id, 'periodo' => '2026-12', 'tipo_corte' => 'Cierre real', 'area_id' => $area->id, 'modalidad' => 'Planilla', 'personas' => 3, 'remuneracion' => 3000];

        $this->postJson('/api/dotacion', $d)->assertCreated();
        $this->postJson('/api/dotacion', $d)->assertStatus(422)->assertJsonValidationErrors('modalidad')
            ->assertJsonPath('errors.modalidad.0', 'Ya hay un registro de dotación con esa empresa, periodo, área, marca y modalidad.');
        $this->postJson('/api/dotacion', ['modalidad' => 'Honorarios'] + $d)->assertCreated();
    }

    public function test_no_acepta_el_mismo_documento_en_la_misma_empresa(): void
    {
        $e = $this->empresa();
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $d = ['empresa_id' => $e->id, 'tipo' => 'Cobrar', 'contraparte' => 'Cliente A', 'documento' => 'F001-1', 'saldo' => 1000];

        $this->postJson('/api/cobros-pagos', $d)->assertCreated();
        $this->postJson('/api/cobros-pagos', $d)->assertStatus(422)->assertJsonValidationErrors('documento');
        $this->postJson('/api/cobros-pagos', ['tipo' => 'Pagar'] + $d)->assertCreated();
        $this->postJson('/api/cobros-pagos', ['documento' => 'F001-2', 'fecha_emision' => '2026-12-10', 'fecha_vencimiento' => '2026-12-01'] + $d)->assertStatus(422)->assertJsonValidationErrors('fecha_vencimiento');
    }

    public function test_los_mensajes_de_la_clave_son_claros(): void
    {
        $u = User::factory()->create(['role' => 'gerencia']);
        $this->actingAs($u, 'api');

        $r = $this->postJson('/api/auth/cambiar-password', ['actual' => 'password', 'nueva' => 'SoloLetrasAqui', 'nueva_confirmation' => 'SoloLetrasAqui']);
        $this->assertStringNotContainsString('validation.', json_encode($r->json()));
    }

    public function test_el_ruc_debe_tener_digito_verificador_correcto(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $this->postJson('/api/empresas', ['ruc' => '20123456789', 'razon_social' => 'MALA SAC'])->assertStatus(422)->assertJsonPath('errors.ruc.0', 'El RUC no es válido: el dígito verificador no coincide.');
        $this->postJson('/api/empresas', ['ruc' => '20131312955', 'razon_social' => 'BUENA SAC'])->assertCreated();
        $this->assertTrue(RucValido::esValido('20131312955'));
        $this->assertFalse(RucValido::esValido('2013131295'));
    }

    public function test_otras_validaciones_de_qa(): void
    {
        $e = $this->empresa();
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $this->postJson('/api/empresas', ['ruc' => '20131312955', 'razon_social' => 'CAP SAC', 'capital_social' => -5])->assertStatus(422)->assertJsonValidationErrors('capital_social');
        $banco = ['empresa_id' => $e->id, 'fecha_corte' => '2026-12-16', 'banco' => 'BCP', 'saldo_extracto' => 100, 'saldo_libros' => 100];
        $this->postJson('/api/bancos', ['ultimos4' => 'abcd'] + $banco)->assertStatus(422)->assertJsonValidationErrors('ultimos4');
        $this->postJson('/api/bancos', ['moneda' => 'USD'] + $banco)->assertStatus(422)->assertJsonValidationErrors('tipo_cambio');
        $this->postJson('/api/bancos', ['fondos_restringidos' => -1] + $banco)->assertStatus(422)->assertJsonValidationErrors('fondos_restringidos');
        $this->postJson('/api/rh-obligaciones', ['empresa_id' => $e->id, 'categoria' => 'CTS', 'caso' => 'X', 'monto' => -10])->assertStatus(422)->assertJsonValidationErrors('monto');
    }
}

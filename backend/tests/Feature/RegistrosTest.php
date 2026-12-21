<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrosTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol]), 'api');
    }

    private function empresa(): Empresa
    {
        return Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
    }

    public function test_rrhh_no_ve_tesoreria_ni_tesoreria_ve_planilla(): void
    {
        $this->como('rrhh')->getJson('/api/bancos')->assertForbidden();
        $this->como('tesoreria')->getJson('/api/dotacion')->assertForbidden();
        $this->como('tesoreria')->getJson('/api/rh-obligaciones')->assertForbidden();
    }

    public function test_menu_depende_del_rol(): void
    {
        $this->como('rrhh')->getJson('/api/auth/me')->assertJsonPath('menu', ['empresas', 'dotacion', 'rh-indicadores', 'rh-obligaciones']);
        $this->como('gerencia')->getJson('/api/auth/me')->assertJsonCount(22, 'menu');
    }

    public function test_tesoreria_registra_banco_con_calculos(): void
    {
        $e = $this->empresa();
        $this->como('tesoreria')->postJson('/api/bancos', [
            'empresa_id' => $e->id, 'fecha_corte' => '2026-12-16', 'banco' => 'BCP',
            'saldo_extracto' => 1000, 'saldo_libros' => 900, 'fondos_restringidos' => 100,
        ])->assertCreated()->assertJsonPath('disponible', '900.00')->assertJsonPath('diferencia_por_conciliar', '100.00')
            ->assertJsonPath('estado', 'Registrado');
    }

    public function test_costo_laboral_no_asume_cero(): void
    {
        $e = $this->empresa();
        $base = ['empresa_id' => $e->id, 'periodo' => '2026-11', 'area_id' => $this->area('Ventas'), 'modalidad' => 'Planilla', 'personas' => 4];

        $this->como('rrhh')->postJson('/api/dotacion', $base + ['remuneracion' => 8000, 'aportes' => 720])
            ->assertCreated()->assertJsonPath('costo_total', null);

        $this->como('rrhh')->postJson('/api/dotacion', ['modalidad' => 'Honorarios'] + $base + ['remuneracion' => 8000, 'aportes' => 720, 'provision' => 1300, 'otros' => 0])
            ->assertCreated()->assertJsonPath('costo_total', '10020.00')->assertJsonPath('costo_por_persona', '2505.00');
    }

    public function test_validaciones_de_formato(): void
    {
        $e = $this->empresa();
        $this->como('rrhh')->postJson('/api/dotacion', ['empresa_id' => $e->id, 'periodo' => '2026-13', 'area_id' => 999999, 'modalidad' => 'Planilla', 'personas' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('periodo');
        $this->como('gerencia')->postJson('/api/empresas', ['ruc' => '123', 'razon_social' => 'X'])->assertStatus(422);
    }

    public function test_solo_gerencia_crea_empresas_y_ruc_es_unico(): void
    {
        $this->como('tesoreria')->postJson('/api/empresas', ['ruc' => '20100000025', 'razon_social' => 'X'])->assertForbidden();
        $this->como('gerencia')->postJson('/api/empresas', ['ruc' => '20100000025', 'razon_social' => 'X'])->assertCreated();
        $this->como('gerencia')->postJson('/api/empresas', ['ruc' => '20100000025', 'razon_social' => 'Y'])->assertStatus(422);
    }

    public function test_validar_no_a_si_mismo_y_validado_no_se_edita(): void
    {
        $e = $this->empresa();
        $id = $this->como('tesoreria')->postJson('/api/flujos', [
            'empresa_id' => $e->id, 'periodo' => '2026-11', 'entrada_salida' => 'Entrada', 'categoria' => 'Ventas', 'importe' => 500,
        ])->assertCreated()->json('id');

        $this->como('tesoreria')->postJson("/api/flujos/$id/validar")->assertForbidden();
        $this->como('gerencia')->postJson("/api/flujos/$id/validar")->assertOk()->assertJsonPath('estado', 'Validado');
        $this->como('tesoreria')->putJson("/api/flujos/$id", ['importe' => 1])->assertStatus(409);
        $this->como('tesoreria')->deleteJson("/api/flujos/$id")->assertStatus(409);

        $this->como('gerencia')->postJson("/api/flujos/$id/reabrir", ['motivo' => 'x'])->assertStatus(422);
        $this->como('gerencia')->postJson("/api/flujos/$id/reabrir", ['motivo' => 'Error en el importe del cobro'])->assertOk()->assertJsonPath('estado', 'Registrado');
    }

    public function test_el_estado_no_se_puede_forzar_desde_el_formulario(): void
    {
        $e = $this->empresa();
        $this->como('tesoreria')->postJson('/api/flujos', [
            'empresa_id' => $e->id, 'periodo' => '2026-11', 'entrada_salida' => 'Salida', 'categoria' => 'Otros', 'importe' => 5, 'estado' => 'Validado',
        ])->assertCreated()->assertJsonPath('estado', 'Registrado');
    }

    public function test_recurso_inexistente_404(): void
    {
        $this->como('gerencia')->getJson('/api/nada')->assertNotFound();
    }
}

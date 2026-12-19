<?php

namespace Tests\Feature;

use App\Models\PlanCuenta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Plan de cuentas: base PCGE editable que sugiere la cuenta y su clasificación. */
class PlanCuentasTest extends TestCase
{
    use RefreshDatabase;

    public function test_viene_con_la_base_y_contabilidad_lo_administra(): void
    {
        $this->assertTrue(PlanCuenta::where('codigo', '70')->where('clasificacion', 'Ingreso')->exists());
        $this->assertTrue(PlanCuenta::where('codigo', '10')->where('grupo_contable', 'Activo')->exists());
        $this->actingAs(User::factory()->create(['role' => 'contabilidad']), 'api');

        $r = $this->getJson('/api/plan-cuentas?por_pagina=100')->assertOk();
        $this->assertGreaterThan(40, $r->json('total'));
        $this->postJson('/api/plan-cuentas', ['codigo' => '7011', 'nombre' => 'Ventas de mercaderías', 'ambito' => 'Resultados', 'clasificacion' => 'Ingreso', 'naturaleza' => 'Acreedor'])->assertCreated();
    }

    public function test_valida_codigo_unico_y_coherencia_del_ambito(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'contabilidad']), 'api');
        $this->postJson('/api/plan-cuentas', ['codigo' => '70', 'nombre' => 'Otra', 'ambito' => 'Resultados', 'clasificacion' => 'Ingreso'])->assertUnprocessable()->assertJsonValidationErrors('codigo');
        $this->postJson('/api/plan-cuentas', ['codigo' => '9999', 'nombre' => 'X', 'ambito' => 'Resultados'])->assertUnprocessable()->assertJsonValidationErrors('clasificacion');
        $this->postJson('/api/plan-cuentas', ['codigo' => '9999', 'nombre' => 'X', 'ambito' => 'Balance', 'grupo_contable' => 'Activo', 'clasificacion' => 'Ingreso'])->assertUnprocessable()->assertJsonValidationErrors('clasificacion');
        $this->postJson('/api/plan-cuentas', ['codigo' => 'AB', 'nombre' => 'X', 'ambito' => 'Balance', 'grupo_contable' => 'Activo'])->assertUnprocessable()->assertJsonValidationErrors('codigo');
    }

    public function test_tesoreria_no_lo_ve(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api')->getJson('/api/plan-cuentas')->assertForbidden();
    }
}

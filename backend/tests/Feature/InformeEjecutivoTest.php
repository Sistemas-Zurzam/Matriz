<?php

namespace Tests\Feature;

use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\Riesgo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Informe ejecutivo: reúne las secciones que el perfil puede ver y no inventa cifras donde no hay datos. */
class InformeEjecutivoTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol): User
    {
        return tap(User::factory()->create(['role' => $rol]), fn ($u) => $this->actingAs($u, 'api'));
    }

    public function test_gerencia_ve_todas_las_secciones_y_los_totales_solo_suman_empresas_con_datos(): void
    {
        $this->como('gerencia');
        $a = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
        Empresa::forceCreate(['ruc' => '20100000025', 'razon_social' => 'SIN DATOS SAC']);
        ContabResultado::forceCreate(['empresa_id' => $a->id, 'periodo' => '2026-11', 'cuenta_contable' => '70', 'concepto_contable' => 'Ventas', 'clasificacion' => 'Ingreso', 'importe_sin_igv' => 1000, 'estado' => 'Validado', 'sustento' => 'doc']);
        Riesgo::forceCreate(['empresa_id' => $a->id, 'riesgo_identificado' => 'Fuga de datos', 'categoria' => 'Tecnológico', 'probabilidad_riesgo' => 4, 'impacto_riesgo' => 5, 'estado_riesgo' => 'Abierto', 'estado' => 'Registrado']);

        $r = $this->getJson('/api/reportes/ejecutivo?periodo=2026-11')->assertOk();
        foreach (['financiero', 'riesgos', 'planes', 'obligaciones', 'calidad', 'hallazgos'] as $s) {
            $r->assertJsonPath("secciones.$s", fn ($v) => is_array($v));
        }
        $this->assertSame(2, $r->json('secciones.financiero.empresas'));
        $this->assertSame(1, $r->json('secciones.financiero.con_datos'));
        $this->assertEquals(1000, $r->json('secciones.financiero.ingresos'));
        $this->assertSame(1, $r->json('secciones.riesgos.por_nivel.Crítico'));
    }

    public function test_sin_datos_los_totales_quedan_vacios_no_en_cero(): void
    {
        $this->como('gerencia');
        Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);

        $r = $this->getJson('/api/reportes/ejecutivo?periodo=2026-11')->assertOk();
        $this->assertSame(0, $r->json('secciones.financiero.con_datos'));
        $this->assertNull($r->json('secciones.financiero.ingresos'));
        $this->assertNull($r->json('secciones.financiero.margen_neto'));
    }

    public function test_cada_perfil_ve_solo_sus_secciones_y_valida_los_filtros(): void
    {
        $this->como('rrhh');
        $r = $this->getJson('/api/reportes/ejecutivo')->assertOk();
        $this->assertArrayNotHasKey('financiero', $r->json('secciones'));
        $this->assertArrayNotHasKey('hallazgos', $r->json('secciones'));

        $this->getJson('/api/reportes/ejecutivo?periodo=2026-13')->assertUnprocessable();
    }
}

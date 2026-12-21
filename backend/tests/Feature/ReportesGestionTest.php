<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Empresa;
use App\Models\Riesgo;
use App\Models\Tributo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Reportes de gestión: catálogo por perfil, datos de control, paginación y exportación auditada. */
class ReportesGestionTest extends TestCase
{
    use RefreshDatabase;

    private function empresa(): Empresa
    {
        return Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
    }

    private function como(string $rol): User
    {
        return tap(User::factory()->create(['role' => $rol]), fn ($u) => $this->actingAs($u, 'api'));
    }

    public function test_cada_perfil_ve_solo_los_reportes_de_sus_areas(): void
    {
        $this->como('gerencia');
        $claves = collect($this->getJson('/api/reportes')->assertOk()->json('reportes'))->pluck('clave')->all();
        $this->assertContains('financiero', $claves);
        $this->assertContains('riesgos', $claves);
        $this->assertContains('calidad', $claves);

        $this->como('rrhh');
        $claves = collect($this->getJson('/api/reportes')->assertOk()->json('reportes'))->pluck('clave')->all();
        $this->assertContains('laboral', $claves);
        $this->assertNotContains('financiero', $claves);
        $this->getJson('/api/reportes/financiero')->assertForbidden();
        $this->getJson('/api/reportes/inexistente')->assertNotFound();
    }

    public function test_el_reporte_trae_datos_de_control_y_no_convierte_lo_faltante_en_cero(): void
    {
        $e = $this->empresa();
        Tributo::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-11', 'tributo' => 'IGV', 'estado_declaracion' => 'Pendiente', 'determinado' => 1000, 'pagado' => 0, 'fecha_vencimiento' => '2026-12-12', 'estado' => 'Registrado']);
        Tributo::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-10', 'tributo' => 'IGV', 'estado_declaracion' => 'Presentada', 'determinado' => 500, 'pagado' => 500, 'estado' => 'Validado']);
        $this->como('gerencia');

        $r = $this->getJson('/api/reportes/tributario')->assertOk();
        $r->assertJsonPath('total', 2)->assertJsonPath('meta.Responsable', auth('api')->user()->name)->assertJsonPath('meta.Estado de validación', 'Incluye 1 registros sin validar')->assertJsonPath('meta.Fuente', 'Registro de tributos');
        $this->assertNull(collect($r->json('data'))->firstWhere('periodo', '2026-11')['base_imponible']);
        $this->getJson('/api/reportes/tributario?periodo=2026-10')->assertJsonPath('total', 1)->assertJsonPath('meta.Estado de validación', 'Todos los registros validados');
    }

    public function test_financiero_y_riesgos_y_paginacion(): void
    {
        $e = $this->empresa();
        foreach (range(1, 20) as $i) {
            Riesgo::forceCreate(['empresa_id' => $e->id, 'riesgo_identificado' => "R$i", 'categoria' => 'Legal', 'probabilidad_riesgo' => 3, 'impacto_riesgo' => 3, 'estado_riesgo' => 'Abierto', 'validacion_cumplimiento' => 'Pendiente', 'estado' => 'Registrado']);
        }
        $this->como('gerencia');

        $this->getJson('/api/reportes/riesgos')->assertJsonCount(15, 'data')->assertJsonPath('last_page', 2)->assertJsonPath('data.0.nivel', 'Alto');
        $f = $this->getJson('/api/reportes/financiero?periodo=2026-11')->assertOk();
        $this->assertNull($f->json('data.0.ingresos'));
        $this->getJson('/api/reportes/financiero?periodo=2026-13')->assertStatus(422);
    }

    public function test_la_calidad_de_informacion_cuenta_validados(): void
    {
        $e = $this->empresa();
        foreach (['Validado', 'Observado'] as $estado) {
            Riesgo::forceCreate(['empresa_id' => $e->id, 'riesgo_identificado' => "R $estado", 'categoria' => 'Legal', 'probabilidad_riesgo' => 3, 'impacto_riesgo' => 3, 'estado_riesgo' => 'Abierto', 'validacion_cumplimiento' => 'Pendiente', 'estado' => $estado]);
        }
        $this->como('gerencia');

        $r = $this->getJson('/api/reportes/calidad')->assertOk();
        $fila = collect($r->json('data'))->firstWhere('informacion', 'Matriz de riesgos');
        $this->assertSame(2, $fila['registros']);
        $this->assertEquals(50, $fila['validados']);
        $this->assertSame(1, $fila['observados']);
    }

    public function test_la_exportacion_se_audita_y_requiere_permiso_de_exportar(): void
    {
        $this->empresa();
        $this->como('gerencia');
        $this->get('/api/reportes/riesgos/excel')->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertSame(1, Auditoria::where('accion', 'exportar')->where('recurso', 'reportes')->count());

        $this->como('tesoreria');
        $this->getJson('/api/reportes/riesgos/excel')->assertForbidden();
    }
}

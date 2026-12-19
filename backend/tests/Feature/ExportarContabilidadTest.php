<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Excel de los estados financieros: contenido, permisos y bitácora. */
class ExportarContabilidadTest extends TestCase
{
    use RefreshDatabase;

    private function hoja(string $url): array
    {
        $r = $this->get($url)->assertOk();
        $ruta = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
        file_put_contents($ruta, $r->streamedContent());
        $filas = IOFactory::load($ruta)->getActiveSheet()->toArray(null, true, false, false);
        unlink($ruta);

        return $filas;
    }

    public function test_exporta_el_estado_de_resultados_con_sus_importes_y_lo_registra(): void
    {
        $e = Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'LIVEX SAC']);
        (new ContabResultado)->forceFill(['empresa_id' => $e->id, 'periodo' => '2026-11', 'tipo_corte' => 'Cierre real', 'cuenta_contable' => '70', 'concepto_contable' => 'Ventas', 'clasificacion' => 'Ingreso', 'importe_sin_igv' => 1000, 'estado' => 'Validado'])->save();
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $f = $this->hoja('/api/contabilidad/exportar/estado-resultados?periodo=2026-11');
        $this->assertStringContainsString('Estado de resultados', $f[0][0]);
        $this->assertSame('LIVEX SAC', $f[4][1]);
        $this->assertSame('Revisado', $f[5][1]);
        $this->assertEquals(1000, $f[6][1]);          // Ingresos
        $this->assertTrue(Auditoria::where('accion', 'exportar')->where('recurso', 'contabilidad')->exists());
    }

    public function test_exporta_los_otros_reportes_y_valida_los_filtros(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $this->assertStringContainsString('Flujo de efectivo', $this->hoja('/api/contabilidad/exportar/flujo-efectivo?anio=2026')[0][0]);
        $this->assertStringContainsString('Situación financiera', $this->hoja('/api/contabilidad/exportar/situacion-financiera')[0][0]);
        $this->getJson('/api/contabilidad/exportar/estado-resultados')->assertUnprocessable();
        $this->getJson('/api/contabilidad/exportar/otro')->assertNotFound();
    }

    public function test_sin_permiso_de_exportar_se_rechaza(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->getJson('/api/contabilidad/exportar/estado-resultados?periodo=2026-11')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'contabilidad']), 'api');
        $this->getJson('/api/contabilidad/exportar/flujo-efectivo?anio=2026')->assertForbidden();
    }
}

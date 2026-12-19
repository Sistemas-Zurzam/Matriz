<?php

namespace Tests\Feature;

use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Estado de resultados: por empresa, con eliminaciones entre vinculadas y la vista gerencial del grupo. */
class EstadoResultadosTest extends TestCase
{
    use RefreshDatabase;

    private function linea(Empresa $e, string $periodo, string $clasif, float $importe, bool $vinculada = false, string $estado = 'Validado'): void
    {
        (new ContabResultado)->forceFill(['empresa_id' => $e->id, 'periodo' => $periodo, 'cuenta_contable' => '7011', 'concepto_contable' => 'x', 'clasificacion' => $clasif,
            'vinculada' => $vinculada, 'importe_sin_igv' => $importe, 'estado' => $estado])->save();
    }

    /** @return array{0: Empresa, 1: Empresa, 2: Empresa} */
    private function grupo(): array
    {
        return [Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'LIVEX SAC']), Empresa::forceCreate(['ruc' => '20100000002', 'razon_social' => 'TEXAJO SAC']), Empresa::forceCreate(['ruc' => '20100000003', 'razon_social' => 'OVERSHARK SAC'])];
    }

    public function test_calcula_subtotales_eliminaciones_y_grupo(): void
    {
        [$livex, $texajo] = $this->grupo();
        $this->linea($livex, '2026-11', 'Ingreso', 1000);
        $this->linea($livex, '2026-11', 'Costo directo', 400, true);            // compra a TEXAJO
        $this->linea($livex, '2026-11', 'Gasto operativo', 200);
        $this->linea($livex, '2026-11', 'Gasto financiero', 50);
        $this->linea($livex, '2026-11', 'Impuesto a la renta', 100);
        $this->linea($texajo, '2026-11', 'Ingreso', 400, true);                 // venta a LIVEX
        $this->linea($texajo, '2026-11', 'Gasto operativo', 100);
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $r = $this->getJson('/api/contabilidad/estado-resultados?periodo=2026-11')->assertOk();
        $lv = collect($r->json('columnas'))->firstWhere('nombre', 'LIVEX SAC')['valores'];
        $this->assertEquals(600, $lv['utilidad_bruta']);
        $this->assertEquals(400, $lv['utilidad_operativa']);
        $this->assertEquals(250, $lv['utilidad_neta']);
        $this->assertEquals(25, $lv['margen_neto']);

        $this->assertEquals(-400, $r->json('eliminaciones.valores.ingresos'));
        $this->assertEquals(-400, $r->json('eliminaciones.valores.costos_directos'));
        $this->assertEquals(1000, $r->json('grupo.valores.ingresos'));          // 1000 + 400 − 400
        $this->assertEquals(0, $r->json('grupo.valores.costos_directos'));
        $this->assertEquals(550, $r->json('grupo.valores.utilidad_neta'));      // 250 de LIVEX + 300 de TEXAJO
        $this->assertSame([], $r->json('avisos'));
    }

    public function test_estado_de_cada_columna_y_aviso_de_descuadre(): void
    {
        [$livex, $texajo, $over] = $this->grupo();
        $this->linea($livex, '2026-11', 'Ingreso', 100);
        $this->linea($livex, '2026-11', 'Costo directo', 300, true);
        $this->linea($texajo, '2026-11', 'Ingreso', 250, true, 'Registrado');   // no cuadra con los 300 de LIVEX
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $r = $this->getJson('/api/contabilidad/estado-resultados?periodo=2026-11')->assertOk();
        $estados = collect($r->json('columnas'))->pluck('estado', 'nombre');
        $this->assertSame('Revisado', $estados['LIVEX SAC']);
        $this->assertSame('Preliminar', $estados['TEXAJO SAC']);
        $this->assertSame('Sin datos', $estados['OVERSHARK SAC']);
        $this->assertSame('Preliminar', $r->json('grupo.estado'));
        $this->assertStringContainsString('no cuadran', implode(' ', $r->json('avisos')));
    }

    public function test_variacion_frente_al_mes_anterior_y_filtro_por_empresa(): void
    {
        [$livex, $texajo] = $this->grupo();
        $this->linea($livex, '2026-10', 'Ingreso', 100);
        $this->linea($livex, '2026-11', 'Ingreso', 150);
        $this->linea($texajo, '2026-11', 'Ingreso', 70);
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $r = $this->getJson('/api/contabilidad/estado-resultados?periodo=2026-11')->assertOk();
        $this->assertEquals(50, collect($r->json('columnas'))->firstWhere('nombre', 'LIVEX SAC')['variacion']);
        $uno = $this->getJson("/api/contabilidad/estado-resultados?periodo=2026-11&empresa_id={$livex->id}")->assertOk();
        $this->assertCount(1, $uno->json('columnas'));
        $this->assertNull($uno->json('grupo'));
    }

    public function test_respeta_permisos_y_alcance_por_empresa(): void
    {
        [$livex, $texajo] = $this->grupo();
        $this->linea($livex, '2026-11', 'Ingreso', 100);
        $this->linea($texajo, '2026-11', 'Ingreso', 70);
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api')->getJson('/api/contabilidad/estado-resultados?periodo=2026-11')->assertForbidden();

        $conta = User::factory()->create(['role' => 'contabilidad']);
        $conta->empresasAsignadas()->attach($livex->id);
        $r = $this->actingAs($conta, 'api')->getJson('/api/contabilidad/estado-resultados?periodo=2026-11')->assertOk();
        $this->assertSame(['LIVEX SAC'], collect($r->json('columnas'))->pluck('nombre')->all());
        $this->getJson("/api/contabilidad/estado-resultados?periodo=2026-11&empresa_id={$texajo->id}")->assertForbidden();
        $this->getJson('/api/contabilidad/estado-resultados?periodo=2026-13')->assertUnprocessable();
    }

    public function test_los_datos_de_ejemplo_dan_un_estado_coherente_y_se_borran(): void
    {
        $this->artisan('db:seed', ['--class' => 'EmpresasSeeder'])->assertSuccessful();
        $this->artisan('contabilidad:demo')->assertSuccessful();
        $this->artisan('contabilidad:demo')->assertFailed();                       // no se duplica
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $nov = $this->getJson('/api/contabilidad/estado-resultados?periodo=2026-11')->assertOk();
        $this->assertSame([], $nov->json('avisos') === [] ? [] : array_filter($nov->json('avisos'), fn ($a) => str_contains($a, 'no cuadran')));
        $this->assertGreaterThan(0, $nov->json('grupo.valores.utilidad_neta'));
        $this->assertSame('Preliminar', $nov->json('grupo.estado'));               // TEXAJO y AGENTO sin validar en noviembre
        $this->assertSame('Sin datos', collect($nov->json('columnas'))->firstWhere('nombre', 'IMPORT')['estado']);
        $this->assertStringContainsString('no cuadran', implode(' ', $this->getJson('/api/contabilidad/estado-resultados?periodo=2026-10')->json('avisos')));

        $this->artisan('contabilidad:demo', ['--borrar' => true])->assertSuccessful();
        $this->assertSame(0, ContabResultado::count());
    }
}

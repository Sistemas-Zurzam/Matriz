<?php

namespace Tests\Feature;

use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\ItemCatalogo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Rentabilidad: el personal sale de las cuentas 62, el grupo elimina vinculadas y los filtros acotan por empresa, área y periodo. */
class RentabilidadTest extends TestCase
{
    use RefreshDatabase;

    private function linea(Empresa $e, string $periodo, string $cuenta, string $clasif, float $importe, bool $vinculada = false, ?int $area = null, string $estado = 'Validado'): void
    {
        (new ContabResultado)->forceFill(['empresa_id' => $e->id, 'periodo' => $periodo, 'cuenta_contable' => $cuenta, 'concepto_contable' => 'x', 'clasificacion' => $clasif,
            'vinculada' => $vinculada, 'importe_sin_igv' => $importe, 'estado' => $estado, 'centro_costo_id' => $area])->save();
    }

    private function empresa(string $ruc, string $nombre): Empresa
    {
        return Empresa::forceCreate(['ruc' => $ruc, 'razon_social' => $nombre]);
    }

    private function gerencia(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
    }

    public function test_el_personal_sale_de_las_cuentas_62_y_no_se_cuenta_dos_veces(): void
    {
        $livex = $this->empresa('20100000017', 'LIVEX SAC');
        $this->linea($livex, '2026-11', '7011', 'Ingreso', 1000);
        $this->linea($livex, '2026-11', '6012', 'Costo directo', 300);
        $this->linea($livex, '2026-11', '6371', 'Gasto operativo', 100);
        $this->linea($livex, '2026-11', '6211', 'Gasto operativo', 200);   // personal
        $this->linea($livex, '2026-11', '6761', 'Gasto financiero', 50);
        $this->linea($livex, '2026-11', '7711', 'Otros ingresos', 999);    // fuera de la rentabilidad operativa
        $this->gerencia();

        $r = $this->getJson('/api/rentabilidad/grupo?periodo=2026-11')->assertOk();
        $f = $r->json('empresas.0');
        $this->assertEquals(1000, $f['ingresos']);
        $this->assertEquals(450, $f['costos']);       // 300 + 100 + 50, sin el personal
        $this->assertEquals(200, $f['personal']);
        $this->assertEquals(350, $f['utilidad']);
        $this->assertEquals(35, $f['margen']);
        $this->assertTrue($r->json('hay_datos'));
    }

    public function test_el_grupo_elimina_vinculadas_y_deja_fuera_a_las_incompletas(): void
    {
        $livex = $this->empresa('20100000017', 'LIVEX SAC');
        $texajo = $this->empresa('20100000025', 'TEXAJO SAC');
        $agento = $this->empresa('20100000033', 'AGENTO SAC');
        $this->linea($livex, '2026-11', '7011', 'Ingreso', 1000);
        $this->linea($livex, '2026-11', '6011', 'Costo directo', 400, true);   // compra a TEXAJO
        $this->linea($livex, '2026-11', '6211', 'Gasto operativo', 100);
        $this->linea($texajo, '2026-11', '7011', 'Ingreso', 400, true);        // venta a LIVEX
        $this->linea($texajo, '2026-11', '6211', 'Gasto operativo', 50);
        $this->linea($agento, '2026-11', '7011', 'Ingreso', 80);               // sin cuenta 62: incompleta
        $this->gerencia();

        $r = $this->getJson('/api/rentabilidad/grupo?periodo=2026-11')->assertOk();
        $this->assertSame([], $r->json('sin_datos'));
        $this->assertEquals(1080, $r->json('ingresos.valor'));                 // 1000 + 400 + 80 − 400 de vinculadas
        $this->assertEquals(0, $r->json('costos.valor'));                      // la compra vinculada se elimina
        $this->assertEquals(150, $r->json('personal.valor'));
        $this->assertEquals(400, $r->json('eliminaciones.ingresos'));
        $this->assertEquals(850, $r->json('utilidad.valor'));                  // 1000 − 100 − 50, sin AGENTO
        $this->assertSame(['AGENTO SAC'], $r->json('incompletas'));
        $ag = collect($r->json('empresas'))->firstWhere('nombre', 'AGENTO SAC');
        $this->assertTrue($ag['incompleto']);
        $this->assertNull($ag['margen']);
    }

    public function test_variaciones_contra_mes_y_ano_anterior(): void
    {
        $livex = $this->empresa('20100000017', 'LIVEX SAC');
        foreach (['2026-11' => 1200, '2026-10' => 1000, '2025-11' => 800] as $p => $ing) {
            $this->linea($livex, $p, '7011', 'Ingreso', $ing);
            $this->linea($livex, $p, '6211', 'Gasto operativo', 100);
        }
        $this->gerencia();

        $r = $this->getJson('/api/rentabilidad/grupo?periodo=2026-11')->assertOk();
        $this->assertEquals(1100, $r->json('utilidad.valor'));
        $this->assertEquals(22.2, $r->json('utilidad.vs_mes'));                // 1100 contra 900
        $this->assertEquals(57.1, $r->json('utilidad.vs_anio'));               // 1100 contra 700
        $this->assertEquals(20, $r->json('ingresos.vs_mes'));
    }

    public function test_filtra_por_empresa_y_por_area(): void
    {
        $livex = $this->empresa('20100000017', 'LIVEX SAC');
        $texajo = $this->empresa('20100000025', 'TEXAJO SAC');
        $ventas = ItemCatalogo::forceCreate(['tipo' => 'centro_costo', 'nombre' => 'Ventas']);
        $mkt = ItemCatalogo::forceCreate(['tipo' => 'centro_costo', 'nombre' => 'Marketing']);
        $this->linea($livex, '2026-11', '7011', 'Ingreso', 1000, false, $ventas->id);
        $this->linea($livex, '2026-11', '6211', 'Gasto operativo', 100, false, $ventas->id);
        $this->linea($livex, '2026-11', '6371', 'Gasto operativo', 300, false, $mkt->id);
        $this->linea($texajo, '2026-11', '7011', 'Ingreso', 500);
        $this->gerencia();

        $ninguna = $this->empresa('20100000009', 'SIN REGISTROS SAC');
        $r0 = $this->getJson('/api/rentabilidad/grupo?periodo=2026-11')->assertOk();
        $this->assertSame(['SIN REGISTROS SAC'], $r0->json('sin_datos'));
        $this->assertNotContains($ninguna->id, array_column($r0->json('empresas'), 'id'));

        $solo = $this->getJson("/api/rentabilidad/grupo?periodo=2026-11&empresa_id={$livex->id}")->assertOk();
        $this->assertCount(1, $solo->json('empresas'));
        $this->assertEquals(1000, $solo->json('ingresos.valor'));

        $area = $this->getJson("/api/rentabilidad/grupo?periodo=2026-11&area_id={$mkt->id}")->assertOk();
        $this->assertEquals(300, collect($area->json('empresas'))->firstWhere('nombre', 'LIVEX SAC')['costos']);
        $this->assertEquals(0, $area->json('ingresos.valor'));

        $this->assertEqualsCanonicalizing([$ventas->id, $mkt->id], array_column($solo->json('opciones.areas'), 'id'));
        $this->assertSame(['2026-11'], $solo->json('opciones.periodos'));
    }

    public function test_detalle_de_empresa_por_area_serie_y_composicion(): void
    {
        $livex = $this->empresa('20100000017', 'LIVEX SAC');
        $ventas = ItemCatalogo::forceCreate(['tipo' => 'centro_costo', 'nombre' => 'Ventas']);
        $adm = ItemCatalogo::forceCreate(['tipo' => 'centro_costo', 'nombre' => 'Administración']);
        $this->linea($livex, '2026-11', '7011', 'Ingreso', 1000, false, $ventas->id);
        $this->linea($livex, '2026-11', '6011', 'Costo directo', 400, false, $ventas->id);
        $this->linea($livex, '2026-11', '6211', 'Gasto operativo', 100, false, $ventas->id);
        $this->linea($livex, '2026-11', '6211', 'Gasto operativo', 60, false, $adm->id);
        $this->linea($livex, '2026-11', '6371', 'Gasto operativo', 40);          // sin área
        $this->linea($livex, '2026-10', '7011', 'Ingreso', 500, false, $ventas->id);
        $this->gerencia();

        $r = $this->getJson("/api/rentabilidad/empresa/{$livex->id}?periodo=2026-11")->assertOk();
        $this->assertEquals('2026-10', $r->json('comparar'));
        $this->assertEquals(1000, $r->json('kpis.ingresos.valor'));
        $this->assertEquals(100, $r->json('kpis.ingresos.vs'));                // contra 500
        $this->assertEquals(400, $r->json('kpis.utilidad.valor'));
        $this->assertEquals(40, $r->json('kpis.utilidad.margen'));
        $areas = collect($r->json('areas'));
        $this->assertSame(['Ventas', 'Administración', 'Sin área asignada'], $areas->pluck('nombre')->all());
        $this->assertFalse($areas[0]['soporte']);
        $this->assertTrue($areas[1]['soporte']);
        $this->assertEquals(-60, $areas[1]['utilidad']);
        $this->assertEquals(400, $r->json('total.utilidad'));                   // la suma de áreas es el total
        $this->assertCount(6, $r->json('serie'));
        $this->assertSame('elegido', $r->json('serie.5.rol'));
        $this->assertSame('comparacion', $r->json('serie.4.rol'));
        $this->assertEquals(600, $r->json('composicion.total'));
        $this->assertEquals(66.7, $r->json('composicion.costos_directos.porcentaje'));
    }

    public function test_periodo_sin_datos_y_comparacion_explicita(): void
    {
        $livex = $this->empresa('20100000017', 'LIVEX SAC');
        $this->linea($livex, '2026-05', '7011', 'Ingreso', 100);
        $this->gerencia();

        $ultimo = $this->getJson('/api/rentabilidad/grupo')->assertOk();            // sin periodo: el último con datos
        $this->assertSame('2026-05', $ultimo->json('periodo'));

        $vacio = $this->getJson('/api/rentabilidad/grupo?periodo=2026-11')->assertOk();
        $this->assertFalse($vacio->json('hay_datos'));
        $this->assertSame('Sin datos', $vacio->json('estado'));

        $r = $this->getJson("/api/rentabilidad/empresa/{$livex->id}?periodo=2026-11&comparar=2026-05")->assertOk();
        $this->assertSame('2026-05', $r->json('comparar'));
    }

    public function test_exige_permiso_y_respeta_el_alcance_por_empresa(): void
    {
        $livex = $this->empresa('20100000017', 'LIVEX SAC');
        $otra = $this->empresa('20100000025', 'OTRA SAC');
        $this->linea($livex, '2026-11', '7011', 'Ingreso', 100);
        $this->linea($otra, '2026-11', '7011', 'Ingreso', 900);

        $this->getJson('/api/rentabilidad/grupo?periodo=2026-11')->assertUnauthorized();

        $u = User::factory()->create(['role' => 'contabilidad']);
        $u->empresasAsignadas()->attach($livex->id);
        $this->actingAs($u, 'api');
        $r = $this->getJson('/api/rentabilidad/grupo?periodo=2026-11')->assertOk();
        $this->assertEquals(100, $r->json('ingresos.valor'));                  // solo ve su empresa
        $this->getJson("/api/rentabilidad/empresa/{$otra->id}?periodo=2026-11")->assertNotFound();
        $this->getJson("/api/rentabilidad/grupo?periodo=2026-11&empresa_id={$otra->id}")->assertForbidden();

        $this->getJson('/api/rentabilidad/grupo?periodo=2026-13')->assertUnprocessable();

        $sin = User::factory()->create(['role' => 'rrhh']);
        $this->actingAs($sin, 'api');
        $this->getJson('/api/rentabilidad/grupo?periodo=2026-11')->assertForbidden();

    }

    public function test_sin_costo_de_personal_la_utilidad_no_se_muestra_como_cero(): void
    {
        $livex = $this->empresa('20100000017', 'LIVEX SAC');
        $this->linea($livex, '2026-11', '7011', 'Ingreso', 1000);
        $this->linea($livex, '2026-11', '6011', 'Costo directo', 400);
        $this->gerencia();

        $g = $this->getJson('/api/rentabilidad/grupo?periodo=2026-11')->assertOk();
        $this->assertNull($g->json('utilidad.valor'));
        $this->assertNull($g->json('margen'));
        $this->assertNull($g->json('total.utilidad'));
        $this->assertNull($g->json('total.personal'));
        $this->assertTrue($g->json('empresas.0.incompleto'));

        $e = $this->getJson("/api/rentabilidad/empresa/{$livex->id}?periodo=2026-11")->assertOk();
        $this->assertTrue($e->json('incompleto'));
        $this->assertNull($e->json('kpis.utilidad.valor'));
        $this->assertNull($e->json('kpis.utilidad.margen'));
        $this->assertNull($e->json('kpis.personal.valor'));
        $this->assertNull($e->json('total.utilidad'));
        $this->assertNull($e->json('total.margen'));
        $this->assertNull(collect($e->json('serie'))->firstWhere('periodo', '2026-10')['utilidad']);   // mes sin datos: vacío, no cero
    }
}

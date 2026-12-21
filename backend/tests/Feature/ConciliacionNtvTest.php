<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\MovimientoBancario;
use App\Models\NtvLinea;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Conciliación de NTV: carga de los 4 reportes, cruce con el banco, estados y alertas. */
class ConciliacionNtvTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol]), 'api');
    }

    private function csv(string $nombre, string $contenido): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, $contenido);
    }

    private function cargar(string $fuente, string $contenido, string $rol = 'tesoreria')
    {
        return $this->como($rol)->post('/api/ntv/importar', ['fuente' => $fuente, 'archivo' => $this->csv("$fuente.csv", $contenido)], ['Accept' => 'application/json']);
    }

    private function escenario(): void
    {
        $a = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'Empresa A']);
        $b = Empresa::forceCreate(['ruc' => '20100000025', 'razon_social' => 'Empresa B']);
        $ca = Cuenta::forceCreate(['empresa_id' => $a->id, 'nombre' => 'BCP A', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco', 'activa' => true]);
        Cuenta::forceCreate(['empresa_id' => $b->id, 'nombre' => 'BBVA B', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco', 'activa' => true]);
        MovimientoBancario::forceCreate(['empresa_id' => $a->id, 'cuenta_id' => $ca->id, 'fecha' => '2026-12-02', 'nro_documento' => '000123', 'concepto' => 'ABONO TRANSF', 'importe' => 500]);
        MovimientoBancario::forceCreate(['empresa_id' => $a->id, 'cuenta_id' => $ca->id, 'fecha' => '2026-12-04', 'nro_documento' => '000456', 'concepto' => 'ABONO TRANSF', 'importe' => 500]);
        MovimientoBancario::forceCreate(['empresa_id' => $a->id, 'cuenta_id' => $ca->id, 'fecha' => '2026-12-05', 'nro_documento' => 'ZZ1', 'concepto' => 'DEPOSITO MISTERIO', 'importe' => 77]);

        $this->cargar('ntv', "NTV,Empresa vendedora,Fecha venta,Total,Separación,Medio separación,Cuenta separación,Op separación,Estado,Marca\n"
            ."NTV-1,Empresa A,01/12/2026,1000,500,Transferencia,BCP A,123,Vigente,Livex\n"
            ."NTV-2,Empresa A,01/12/2026,800,0,,,,Anulada,Livex\n"
            ."NTV-3,Empresa A,01/12/2026,300,100,Transferencia,,,Vigente,Livex\n"
            ."NTV-4,Empresa A,01/12/2026,200,200,Transferencia,BBVA B,999,Vigente,Livex\n")->assertOk();
        $this->cargar('entregas', "NTV,Estado logístico,Fecha entrega,Cobrado,Medio,Cuenta,Op,Costo distribución\n"
            ."NTV-1,Entregado,03/12/2026,500,Transferencia,BCP A,456,15\n"
            ."NTV-2,Entregado,03/12/2026,0,,,,10\n")->assertOk();
    }

    public function test_cruza_las_fuentes_y_marca_diferencias(): void
    {
        $this->escenario();
        $d = $this->como('gerencia')->getJson('/api/ntv/conciliacion')->assertOk()->json();
        $por = collect($d['ntvs'])->keyBy('ntv');
        $this->assertSame('Conciliada', $por['NTV-1']['estado']);
        $this->assertSame([], $por['NTV-1']['hallazgos']);
        $tipos = fn ($n) => collect($por[$n]['hallazgos'])->pluck('tipo')->sort()->values()->all();
        $this->assertContains('EST', $tipos('NTV-2'));
        $this->assertSame(['NI', 'SC', 'SRZ'], array_values(array_intersect(['NI', 'SC', 'SRZ'], $tipos('NTV-3'))));
        $this->assertContains('SC', $tipos('NTV-3'));
        $this->assertContains('FON', $tipos('NTV-4'));
        $this->assertSame(1, $d['ingresos_sin_ntv']);
        $this->assertSame(1, $d['por_estado']['Conciliada']);
        $this->assertTrue($d['banco_cargado']);
    }

    public function test_no_asume_lo_que_no_se_cargo(): void
    {
        Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'Empresa A']);
        $this->cargar('ntv', "NTV,Empresa,Fecha,Total,Separación,Medio,Cuenta,Op\nNTV-9,Empresa A,01/12/2026,100,100,Transferencia,BCP A,555\n")->assertOk();
        $x = $this->como('gerencia')->getJson('/api/ntv/conciliacion')->assertOk()->json('ntvs.0');
        $this->assertSame([], $x['hallazgos']);          // sin banco ni logístico cargados no se inventan diferencias
        $this->assertFalse($this->como('gerencia')->getJson('/api/ntv/conciliacion')->json('banco_cargado'));
    }

    public function test_conciliar_abre_alertas_sin_duplicar_y_las_deja_con_evidencia_al_resolverse(): void
    {
        $this->escenario();
        $g = $this->como('gerencia');
        $r = $g->postJson('/api/ntv/conciliar')->assertOk()->json();
        $this->assertGreaterThan(3, $r['abiertas']);
        $total = Alerta::count();
        $this->assertTrue(Alerta::where('tipo', 'SC')->where('ntv', 'NTV-3')->where('area', 'Tesorería')->exists());
        $this->como('gerencia')->postJson('/api/ntv/conciliar')->assertOk()->assertJsonPath('abiertas', 0);
        $this->assertSame($total, Alerta::count());

        // se completa la cuenta de la NTV-3 con un nuevo reporte: la diferencia ya no existe y la alerta pasa a «Con evidencia»
        NtvLinea::where('ntv', 'NTV-3')->where('fuente', 'ntv')->update(['cuenta' => 'BCP A', 'operacion' => '123']);
        $this->como('gerencia')->postJson('/api/ntv/conciliar')->assertOk();
        $this->assertSame('Con evidencia', Alerta::where('tipo', 'SC')->where('ntv', 'NTV-3')->first()->estado);
        $d = $this->como('gerencia')->getJson('/api/ntv/conciliacion/NTV-3')->assertOk()->json();
        $this->assertNotEmpty($d['lineas']);
    }

    public function test_importacion_valida_duplicados_y_permisos(): void
    {
        $this->escenario();
        $r = $this->cargar('ntv', "NTV,Empresa vendedora,Fecha venta,Total\nNTV-1,Empresa A,01/12/2026,1000\n")->assertOk()->json();
        $this->assertSame(1, $r['creadas'] + $r['duplicadas']);
        $this->cargar('ntv', "NTV,Empresa vendedora,Fecha venta,Total\nNTV-7,Empresa Desconocida,01/12/2026,100\n")->assertStatus(422)->assertJsonPath('total_errores', 1);
        $this->cargar('ntv', "Cliente,Monto\nX,1\n")->assertStatus(422);
        $this->como('tesoreria')->postJson('/api/ntv/conciliar')->assertOk();
        $this->como('rrhh')->getJson('/api/ntv/conciliacion')->assertForbidden();
    }

    public function test_indicadores_comerciales_y_marca_de_no_confiable(): void
    {
        $this->escenario();
        $i = $this->como('gerencia')->getJson('/api/ntv/conciliacion')->assertOk()->json('indicadores');

        $this->assertSame(3, $i['ntv_vigentes']);
        $this->assertEquals(1500, $i['venta_registrada']);
        $this->assertEquals(1300, $i['venta_cobrada']);
        $this->assertEquals(1000, $i['venta_entregada']);
        $this->assertEquals(500, $i['ticket_promedio']);
        $this->assertEquals(15, $i['costo_logistico_por_pedido']);
        $this->assertEquals(76.9, $i['cobros_conciliados_pct']);
        $this->assertEquals(33.3, $i['ntv_conciliadas_pct']);
        $this->assertFalse($i['confiable']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\MovimientoBancario;
use App\Models\ReglaCategoria;
use App\Models\SaldoDiario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Tesorería T3: extracto bancario, clasificación por reglas y flujo de caja diario con cuadre. */
class FlujoCajaTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol]), 'api');
    }

    private function cuenta(string $ruc = '20100000017'): Cuenta
    {
        $e = Empresa::forceCreate(['ruc' => $ruc, 'razon_social' => "E $ruc"]);

        return Cuenta::forceCreate(['empresa_id' => $e->id, 'nombre' => 'BCP', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco', 'activa' => true]);
    }

    private function csv(string $contenido, string $nombre = 'extracto.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, $contenido);
    }

    private const EXTRACTO = "Banco de prueba\nCuenta 123\nFecha,N° Operación,Código,Descripción,Cargo,Abono\n02/12/2026,1001,A1,ABONO PLIN / QR CLIENTE,,\"1,500.00\"\n03/12/2026,1002,B1,COMISION MANTENIMIENTO,15.00,\n03/12/2026,1003,B2,PAGO PROVEEDOR XYZ,\"400.50\",\n";

    public function test_importa_extracto_reconoce_columnas_y_clasifica_con_reglas(): void
    {
        $c = $this->cuenta();
        ReglaCategoria::forceCreate(['texto' => 'plin', 'categoria' => 'Cobranzas PLIN / QR', 'prioridad' => 0]);
        ReglaCategoria::forceCreate(['texto' => 'comision', 'categoria' => 'Gastos bancarios', 'prioridad' => 0]);
        $t = $this->como('tesoreria');

        $sim = $t->post('/api/flujo-caja/importar', ['archivo' => $this->csv(self::EXTRACTO), 'cuenta_id' => $c->id, 'simular' => 1], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertTrue($sim['ok']);
        $this->assertSame(3, $sim['leidas']);
        $this->assertSame(1, $sim['sin_categoria']);
        $this->assertSame(0, MovimientoBancario::count());                      // simular no guarda

        $r = $t->post('/api/flujo-caja/importar', ['archivo' => $this->csv(self::EXTRACTO), 'cuenta_id' => $c->id], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertSame(3, $r['creadas']);
        $this->assertEquals(1500, MovimientoBancario::where('nro_documento', '1001')->value('importe'));
        $this->assertEquals(-400.5, MovimientoBancario::where('nro_documento', '1003')->value('importe'));
        $this->assertSame('Gastos bancarios', MovimientoBancario::where('nro_documento', '1002')->value('categoria'));
        $this->assertNull(MovimientoBancario::where('nro_documento', '1003')->value('categoria'));

        // Cargar el mismo extracto otra vez no duplica.
        $r2 = $t->post('/api/flujo-caja/importar', ['archivo' => $this->csv(self::EXTRACTO), 'cuenta_id' => $c->id], ['Accept' => 'application/json'])->json();
        $this->assertSame(0, $r2['creadas']);
        $this->assertSame(3, $r2['duplicadas']);
        $this->assertSame(3, MovimientoBancario::count());
    }

    public function test_todo_o_nada_y_formato_invalido(): void
    {
        $c = $this->cuenta();
        $t = $this->como('tesoreria');
        $malo = "Fecha,Concepto,Importe\n02/12/2026,Bien,100\n31/02/2026,Mal fecha,50\n03/12/2026,Mal importe,abc\n";
        $r = $t->post('/api/flujo-caja/importar', ['archivo' => $this->csv($malo), 'cuenta_id' => $c->id], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertFalse($r['ok']);
        $this->assertSame(2, $r['total_errores']);
        $this->assertSame(0, MovimientoBancario::count());                      // una fila mala cancela todo
        $t->post('/api/flujo-caja/importar', ['archivo' => $this->csv("a,b\n1,2\n"), 'cuenta_id' => $c->id], ['Accept' => 'application/json'])->assertStatus(422);
        // RR. HH. no puede cargar extractos.
        $this->como('rrhh')->post('/api/flujo-caja/importar', ['archivo' => $this->csv(self::EXTRACTO), 'cuenta_id' => $c->id], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_flujo_mensual_cuadre_y_cierre_del_periodo(): void
    {
        $c = $this->cuenta();
        ReglaCategoria::forceCreate(['texto' => 'plin', 'categoria' => 'Cobranzas PLIN / QR']);
        ReglaCategoria::forceCreate(['texto' => 'comision', 'categoria' => 'Gastos bancarios']);
        $t = $this->como('tesoreria');
        $t->post('/api/flujo-caja/importar', ['archivo' => $this->csv(self::EXTRACTO), 'cuenta_id' => $c->id], ['Accept' => 'application/json'])->assertOk();
        // Sin saldos del extracto el cuadre no se puede verificar (no se asume).
        $d = $t->getJson("/api/flujo-caja?cuenta_id={$c->id}&periodo=2026-12")->assertOk()->json();
        $this->assertFalse($d['cuadre']['verificable']);
        $this->assertNull($d['diferencia']);
        $this->assertEquals(1500, $d['ingresos']);
        $this->assertEquals(415.5, $d['egresos']);
        $this->assertSame(1, $d['cuadre']['sin_categoria']);

        SaldoDiario::forceCreate(['empresa_id' => $c->empresa_id, 'cuenta_id' => $c->id, 'fecha' => '2026-11-30', 'saldo_cierre' => 1000]);
        SaldoDiario::forceCreate(['empresa_id' => $c->empresa_id, 'cuenta_id' => $c->id, 'fecha' => '2026-12-31', 'saldo_cierre' => 2084.5]);
        $d = $t->getJson("/api/flujo-caja?cuenta_id={$c->id}&periodo=2026-12")->json();
        $this->assertEquals(2084.5, $d['saldo_final_calculado']);
        $this->assertEquals(0, $d['diferencia']);
        $this->assertTrue($d['cuadre']['cuadra']);
        $this->assertFalse($d['cuadre']['puede_cerrar']);                       // falta categorizar un movimiento
        $conMov = array_values(array_filter($d['dias'], fn ($x) => $x['movimientos'] > 0));
        $this->assertCount(2, $conMov);
        $this->assertGreaterThan(2, count($d['dias']));                          // los días sin movimiento también aparecen y mantienen el saldo
        $this->assertEquals(2500, $conMov[0]['saldo']);
        $this->assertNotNull($d['dias'][0]['dia']);
        $this->assertSame(2, $d['indicadores']['dias_con_movimiento']);
        $this->assertNotNull($d['indicadores']['saldo_mas_alto']);
        $this->assertNotNull($d['indicadores']['egreso_por_sol_ingresado']);
        $this->assertNotNull($d['ingresos_por_categoria'][0]['porcentaje']);
        $this->assertNotEmpty($d['resumen_texto']);

        $g = $this->como('gerencia');
        $g->postJson('/api/flujo-caja/cerrar', ['cuenta_id' => $c->id, 'periodo' => '2026-12'])->assertStatus(422);
        // Categoriza el movimiento pendiente (edición genérica) y entonces sí cierra.
        $id = MovimientoBancario::whereNull('categoria')->value('id');
        $t = $this->como('tesoreria');
        $t->putJson("/api/movimientos-bancarios/$id", ['categoria' => 'Proveedores', 'beneficiario' => 'XYZ'])->assertOk();
        $t->postJson('/api/flujo-caja/cerrar', ['cuenta_id' => $c->id, 'periodo' => '2026-12'])->assertForbidden();   // tesorería no valida
        $g = $this->como('gerencia');
        $this->assertSame(3, $g->postJson('/api/flujo-caja/cerrar', ['cuenta_id' => $c->id, 'periodo' => '2026-12'])->assertOk()->json('validados'));
        $this->assertSame('Validado', $g->getJson("/api/flujo-caja?cuenta_id={$c->id}&periodo=2026-12")->json('estado'));
        $this->como('tesoreria')->putJson("/api/movimientos-bancarios/$id", ['categoria' => 'Otros egresos'])->assertStatus(409);
        $g = $this->como('gerencia');    // validado no se edita
        $this->assertSame(3, $g->postJson('/api/flujo-caja/reabrir', ['cuenta_id' => $c->id, 'periodo' => '2026-12', 'motivo' => 'Se corrige una categoría'])->json('reabiertos'));

        // Un saldo final que no coincide impide cerrar.
        SaldoDiario::where('fecha', '2026-12-31')->update(['saldo_cierre' => 2000]);
        $d = $g->getJson("/api/flujo-caja?cuenta_id={$c->id}&periodo=2026-12")->json();
        $this->assertEquals(-84.5, $d['diferencia']);
        $g->postJson('/api/flujo-caja/cerrar', ['cuenta_id' => $c->id, 'periodo' => '2026-12'])->assertStatus(422);
    }

    public function test_clasificar_con_reglas_nuevas_y_alcance(): void
    {
        $c = $this->cuenta('20100000017');
        $otra = $this->cuenta('20100000025');
        $t = $this->como('tesoreria');
        $t->post('/api/flujo-caja/importar', ['archivo' => $this->csv(self::EXTRACTO), 'cuenta_id' => $c->id], ['Accept' => 'application/json'])->assertOk();
        $t->postJson('/api/reglas-categoria', ['texto' => 'proveedor xyz', 'categoria' => 'Proveedores'])->assertCreated();
        $t->postJson('/api/reglas-categoria', ['texto' => 'proveedor xyz', 'categoria' => 'Otros'])->assertStatus(422);     // regla repetida
        $this->assertSame(1, $t->postJson('/api/flujo-caja/clasificar', ['cuenta_id' => $c->id, 'periodo' => '2026-12'])->json('clasificados'));
        $this->assertSame(0, MovimientoBancario::whereNull('categoria')->where('cuenta_id', $c->id)->where('nro_documento', '1003')->count());

        $u = User::factory()->create(['role' => 'tesoreria']);
        $u->empresasAsignadas()->attach($otra->empresa_id);
        $this->actingAs($u, 'api')->getJson("/api/flujo-caja?cuenta_id={$c->id}&periodo=2026-12")->assertNotFound();   // cuenta de otra empresa
    }
}

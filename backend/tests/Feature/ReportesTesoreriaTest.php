<?php

namespace Tests\Feature;

use App\Models\Banco;
use App\Models\CobroPago;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\PartidaConciliacion;
use App\Models\SaldoDiario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tesorería T5: antigüedad de cuentas, conciliación bancaria y reporte en Excel. */
class ReportesTesoreriaTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol]), 'api');
    }

    private function empresa(string $ruc = '20100000017'): Empresa
    {
        return Empresa::forceCreate(['ruc' => $ruc, 'razon_social' => "E $ruc"]);
    }

    private function cp(Empresa $e, string $tipo, float $saldo, ?string $vence, string $doc, bool $vinc = false): void
    {
        CobroPago::forceCreate(['empresa_id' => $e->id, 'tipo' => $tipo, 'contraparte' => 'Cliente '.$doc[0], 'documento' => $doc, 'saldo' => $saldo, 'fecha_vencimiento' => $vence, 'fecha_corte' => '2026-12-31', 'vinculada' => $vinc]);
    }

    public function test_antiguedad_por_tramos_sin_asumir_corriente_lo_que_no_tiene_fecha(): void
    {
        $e = $this->empresa();
        $this->cp($e, 'Cobrar', 100, '2026-12-31', 'A1');      // vence hoy: corriente
        $this->cp($e, 'Cobrar', 200, '2026-12-20', 'A2');      // 11 días
        $this->cp($e, 'Cobrar', 300, '2026-11-01', 'A3');      // 60 días
        $this->cp($e, 'Cobrar', 400, '2026-10-01', 'A4');      // 91 días
        $this->cp($e, 'Cobrar', 500, null, 'A5');              // sin vencimiento
        $this->cp($e, 'Cobrar', 900, '2026-11-15', 'A6', true); // vinculada
        $this->cp($e, 'Pagar', 700, '2026-11-20', 'B1');       // 41 días

        $g = $this->como('gerencia');
        $d = $g->getJson('/api/tesoreria/antiguedad?fecha=2026-12-31')->assertOk()->json();
        $t = $d['por_cobrar']['totales'];
        $this->assertEquals([100, 200, 300, 0, 400, 500], [$t['corriente'], $t['d1_30'], $t['d31_60'], $t['d61_90'], $t['d90_mas'], $t['sin_vencimiento']]);
        $this->assertEquals(1500, $d['por_cobrar']['total']);
        $this->assertEquals(900, $d['por_cobrar']['vinculadas_excluidas']);
        $this->assertEquals(900, $d['por_cobrar']['vencido']);
        $this->assertEquals(700, $d['por_pagar']['totales']['d31_60']);
        // Con una empresa elegida las vinculadas sí entran.
        $this->assertEquals(2400, $g->getJson('/api/tesoreria/antiguedad?fecha=2026-12-31&empresa_id='.$e->id)->json('por_cobrar.total'));
        $this->como('rrhh')->getJson('/api/tesoreria/antiguedad')->assertForbidden();
    }

    public function test_conciliacion_explica_la_diferencia_con_partidas_pendientes(): void
    {
        $e = $this->empresa();
        $c = Cuenta::forceCreate(['empresa_id' => $e->id, 'nombre' => 'BCP ····1111', 'entidad' => 'BCP', 'ultimos4' => '1111', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco', 'activa' => true]);
        $otra = Cuenta::forceCreate(['empresa_id' => $e->id, 'nombre' => 'BBVA', 'entidad' => 'BBVA', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco', 'activa' => true]);
        SaldoDiario::forceCreate(['empresa_id' => $e->id, 'cuenta_id' => $c->id, 'fecha' => '2026-12-31', 'saldo_cierre' => 10000]);
        Banco::forceCreate(['empresa_id' => $e->id, 'banco' => 'BCP', 'ultimos4' => '1111', 'moneda' => 'PEN', 'fecha_corte' => '2026-12-31', 'saldo_libros' => 9000]);
        $t = $this->como('tesoreria');

        $d = $t->getJson('/api/tesoreria/conciliacion?fecha=2026-12-31')->assertOk()->json();
        $f = collect($d['cuentas'])->firstWhere('cuenta_id', $c->id);
        $this->assertEquals(1000, $f['diferencia']);
        $this->assertSame('Con diferencia', $f['estado']);
        $this->assertSame('Sin datos', collect($d['cuentas'])->firstWhere('cuenta_id', $otra->id)['estado']);   // sin saldos no se concilia

        // Un pago emitido aún no cobrado (+800) y un cargo bancario no registrado (−50) explican 750; quedan 250.
        $p1 = $t->postJson('/api/tesoreria/partidas', ['empresa_id' => $e->id, 'cuenta_id' => $c->id, 'fecha' => '2026-12-28', 'tipo' => 'Pago emitido aún no cobrado', 'concepto' => 'Cheque 123', 'importe' => 800])->assertCreated()->json();
        $t->postJson('/api/tesoreria/partidas', ['empresa_id' => $e->id, 'cuenta_id' => $c->id, 'fecha' => '2026-12-30', 'tipo' => 'Cargo del banco no registrado en libros', 'concepto' => 'Comisión', 'importe' => 50])->assertCreated();
        $t->postJson('/api/tesoreria/partidas', ['empresa_id' => $e->id, 'cuenta_id' => $c->id, 'fecha' => '2026-12-30', 'tipo' => 'Otro', 'concepto' => 'x', 'importe' => 5])->assertStatus(422);
        $t->postJson('/api/tesoreria/partidas', ['empresa_id' => $e->id, 'cuenta_id' => $c->id, 'fecha' => '2026-12-30', 'tipo' => 'Depósito en tránsito', 'concepto' => 'x', 'importe' => -5])->assertStatus(422);
        $f = collect($t->getJson('/api/tesoreria/conciliacion?fecha=2026-12-31')->json('cuentas'))->firstWhere('cuenta_id', $c->id);
        $this->assertEquals(750, $f['partidas_pendientes']);
        $this->assertEquals(250, $f['sin_explicar']);

        $t->postJson('/api/tesoreria/partidas', ['empresa_id' => $e->id, 'cuenta_id' => $c->id, 'fecha' => '2026-12-31', 'tipo' => 'Abono del banco no registrado en libros', 'concepto' => 'Depósito cliente', 'importe' => 250])->assertCreated();
        $f = collect($t->getJson('/api/tesoreria/conciliacion?fecha=2026-12-31')->json('cuentas'))->firstWhere('cuenta_id', $c->id);
        $this->assertSame('Conciliada', $f['estado']);

        // Al conciliar el cheque (se cobró el 3/1) deja de ser pendiente desde esa fecha, pero sigue pendiente al 31/12.
        $t->postJson("/api/tesoreria/partidas/{$p1['id']}/conciliar", ['fecha_conciliada' => '2027-01-03'])->assertOk();
        $this->assertEquals(1000, collect($t->getJson('/api/tesoreria/conciliacion?fecha=2026-12-31')->json('cuentas'))->firstWhere('cuenta_id', $c->id)['partidas_pendientes']);
        $this->assertEquals(200, collect($t->getJson('/api/tesoreria/conciliacion?fecha=2027-01-05')->json('cuentas'))->firstWhere('cuenta_id', $c->id)['partidas_pendientes']);   // el cheque ya no pesa
        $this->como('rrhh')->getJson('/api/tesoreria/conciliacion')->assertForbidden();
    }

    public function test_reporte_excel_incluye_solo_lo_que_el_perfil_puede_exportar(): void
    {
        $e = $this->empresa();
        $this->cp($e, 'Cobrar', 100, '2026-12-01', 'A1');
        $r = $this->como('gerencia')->get('/api/tesoreria/reporte?fecha=2026-12-31');
        $r->assertOk();
        $this->assertStringContainsString('spreadsheetml', $r->headers->get('content-type'));
        $this->como('rrhh')->getJson('/api/tesoreria/reporte')->assertForbidden();
        $this->assertDatabaseHas('auditoria', ['accion' => 'exportar', 'recurso' => 'tesoreria']);
    }

    public function test_alcance_de_partidas(): void
    {
        $e1 = $this->empresa('20100000017');
        $e2 = $this->empresa('20100000025');
        $c2 = Cuenta::forceCreate(['empresa_id' => $e2->id, 'nombre' => 'BCP', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco', 'activa' => true]);
        $u = User::factory()->create(['role' => 'tesoreria']);
        $u->empresasAsignadas()->attach($e1->id);
        $this->actingAs($u, 'api')->postJson('/api/tesoreria/partidas', ['empresa_id' => $e2->id, 'cuenta_id' => $c2->id, 'fecha' => '2026-12-01', 'tipo' => 'Depósito en tránsito', 'concepto' => 'x', 'importe' => 5])->assertForbidden();
    }
}

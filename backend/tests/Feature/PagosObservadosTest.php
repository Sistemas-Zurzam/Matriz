<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\MovimientoBancario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tesorería T4: pagos observados, prioridad por monto, flujo de sustento y conformidad por otra persona. */
class PagosObservadosTest extends TestCase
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

    private function mov(Cuenta $c, float $importe, ?string $cat = null, ?string $benef = null, string $concepto = 'PAGO'): MovimientoBancario
    {
        return MovimientoBancario::forceCreate(['empresa_id' => $c->empresa_id, 'cuenta_id' => $c->id, 'fecha' => '2026-12-05', 'concepto' => $concepto, 'importe' => $importe, 'categoria' => $cat, 'beneficiario' => $benef]);
    }

    public function test_detecta_observados_con_prioridad_por_monto_y_tarjetas(): void
    {
        $c = $this->cuenta();
        $alta = $this->mov($c, -12000);                                                    // sin categoría ni beneficiario
        $this->mov($c, -4000, 'Asesorías, gestión y otros pagos', 'Consultor SAC');        // categoría genérica → media
        $this->mov($c, -500, 'Proveedores', null);                                         // sin beneficiario → baja
        $this->mov($c, -9000, 'Proveedores', 'Prov SA');                                   // completo: no se observa
        $this->mov($c, -7000, 'Transferencias internas');                                  // transferencia interna: fuera
        $this->mov($c, 5000);                                                              // ingreso: fuera

        $d = $this->como('tesoreria')->getJson('/api/pagos-observados')->assertOk()->json();
        $this->assertCount(3, $d['pagos']);
        $this->assertSame(['Alta', 'Media', 'Baja'], array_column($d['pagos'], 'prioridad'));
        $this->assertContains('Sin categoría', $d['pagos'][0]['motivos']);
        $this->assertContains('Identificar al beneficiario del pago', $d['pagos'][2]['que_falta']);
        $this->assertEquals(16500, $d['tarjetas']['pendiente']['monto']);
        $this->assertEquals(12000, $d['tarjetas']['prioridad_alta']['monto']);
        $this->assertEquals(round(16500 / 25500 * 100, 1), $d['tarjetas']['pendiente']['porcentaje_egresos']);   // sin transferencias internas ni ingresos
        $this->assertSame('Alta', $this->como('tesoreria')->getJson('/api/pagos-observados?prioridad=Alta')->json('pagos.0.prioridad'));
        $this->assertSame($alta->id, $d['pagos'][0]['id']);
    }

    public function test_umbrales_configurables_solo_por_gerencia(): void
    {
        $c = $this->cuenta();
        $this->mov($c, -2000);
        $this->como('tesoreria')->putJson('/api/pagos-observados/ajustes', ['umbral_alta' => 1500, 'umbral_media' => 500, 'categorias_genericas' => ['Otros egresos']])->assertForbidden();
        $g = $this->como('gerencia');
        $g->putJson('/api/pagos-observados/ajustes', ['umbral_alta' => 500, 'umbral_media' => 900, 'categorias_genericas' => []])->assertStatus(422);   // media no puede superar a alta
        $g->putJson('/api/pagos-observados/ajustes', ['umbral_alta' => 1500, 'umbral_media' => 500, 'categorias_genericas' => ['Otros egresos']])->assertOk();
        $this->assertSame('Alta', $this->como('tesoreria')->getJson('/api/pagos-observados')->json('pagos.0.prioridad'));
    }

    public function test_flujo_de_sustento_y_conformidad_por_otra_persona(): void
    {
        Storage::fake();
        $c = $this->cuenta();
        $m = $this->mov($c, -3500);
        $t = $this->como('tesoreria');
        $t->postJson("/api/pagos-observados/{$m->id}/sustentar", [])->assertStatus(422);                         // falta beneficiario
        $t->postJson("/api/pagos-observados/{$m->id}/sustentar", ['beneficiario' => 'Consultor SAC'])->assertStatus(422);   // falta sustento
        $t->post("/api/pagos-observados/{$m->id}/archivo", ['archivo' => UploadedFile::fake()->create('factura.pdf', 20, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();
        $t->postJson("/api/pagos-observados/{$m->id}/sustentar", ['beneficiario' => 'Consultor SAC', 'observacion_pago' => 'Factura E001-45'])->assertOk()->assertJsonPath('sustento_estado', 'Sustentado');

        $t->postJson("/api/pagos-observados/{$m->id}/conforme")->assertForbidden();                              // tesorería no da conformidad
        $g = $this->como('gerencia');
        $g->postJson("/api/pagos-observados/{$m->id}/conforme")->assertOk()->assertJsonPath('sustento_estado', 'Conforme');
        $this->assertSame(1, $g->getJson('/api/pagos-observados?estado=Conforme')->json('tarjetas.sustentados.cantidad'));
        $this->assertSame(0, $g->getJson('/api/pagos-observados')->json('tarjetas.pendiente.cantidad'));
        $this->como('tesoreria')->postJson("/api/pagos-observados/{$m->id}/sustentar", ['beneficiario' => 'Otro'])->assertStatus(409);   // ya tiene conformidad
        $this->como('gerencia')->postJson("/api/pagos-observados/{$m->id}/reabrir", ['motivo' => 'corto'])->assertStatus(422);
        $this->como('gerencia')->postJson("/api/pagos-observados/{$m->id}/reabrir", ['motivo' => 'Falta confirmar el RUC'])->assertOk()->assertJsonPath('sustento_estado', 'Pendiente');
    }

    public function test_quien_sustenta_no_da_la_conformidad_y_se_respeta_el_alcance(): void
    {
        $c1 = $this->cuenta('20100000017');
        $c2 = $this->cuenta('20100000025');
        $m1 = $this->mov($c1, -3500, null, 'X');
        $m2 = $this->mov($c2, -3500, null, 'Y');
        $g = $this->como('gerencia');
        $g->postJson("/api/pagos-observados/{$m1->id}/sustentar", ['sustento' => 'Contrato 12'])->assertOk();
        $g->postJson("/api/pagos-observados/{$m1->id}/conforme")->assertForbidden();                             // el mismo usuario
        $u = User::factory()->create(['role' => 'tesoreria']);
        $u->empresasAsignadas()->attach($c1->empresa_id);
        $t = $this->actingAs($u, 'api');
        $this->assertCount(1, $t->getJson('/api/pagos-observados')->json('pagos'));
        $t->postJson("/api/pagos-observados/{$m2->id}/sustentar", ['sustento' => 'x'])->assertNotFound();
        $this->como('rrhh')->getJson('/api/pagos-observados')->assertForbidden();
    }

    public function test_puntos_a_revisar_detecta_repetidos_y_documentos(): void
    {
        $c = $this->cuenta();
        $this->mov($c, -5000, 'Ventas', null, 'SERVICIO X');
        $this->mov($c, -5000, 'Ventas', null, 'SERVICIO X');
        $this->mov($c, -200, 'Ventas', 'Prov', 'OTRO');

        $p = $this->como('gerencia')->getJson('/api/pagos-observados')->assertOk()->json('puntos_a_revisar');

        $this->assertCount(1, $p['repetidos']);
        $this->assertSame(2, $p['repetidos'][0]['veces']);
        $this->assertSame(10000.0, (float) $p['repetidos'][0]['total']);
        $this->assertSame(2, $p['sin_beneficiario']);
        $this->assertCount(4, $p['documentos_a_solicitar']);
    }

    public function test_plan_de_accion_asigna_sustento_a_tesoreria_sin_duplicar(): void
    {
        $tes = User::factory()->create(['role' => 'tesoreria']);
        $c = $this->cuenta();
        $this->mov($c, -12000);

        $this->como('gerencia');
        $a = $this->postJson('/api/pagos-observados/plan-accion', ['periodo' => '2026-12'])->assertCreated()->json();
        $this->assertSame('Alta', $a['prioridad']);
        $this->assertSame($tes->id, $a['responsable_id']);
        $this->postJson('/api/pagos-observados/plan-accion', ['periodo' => '2026-12'])->assertStatus(201);
        $this->assertSame(1, Alerta::where('tipo', 'POB')->count());
        $this->postJson('/api/pagos-observados/plan-accion', ['periodo' => '2025-01'])->assertStatus(422);
    }

    public function test_tesoreria_no_cambia_umbrales_ni_asigna_planes(): void
    {
        $this->como('tesoreria');
        $this->putJson('/api/pagos-observados/ajustes', ['umbral_alta' => 9000, 'umbral_media' => 1000, 'categorias_genericas' => ['Otros']])->assertForbidden();
        $this->postJson('/api/pagos-observados/plan-accion', ['periodo' => '2026-12'])->assertForbidden();
    }
}

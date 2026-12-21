<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\PagoProgramado;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Programación de pagos: control dual, quien propone no aprueba y los montos altos piden dos aprobadores distintos. */
class PagosProgramadosTest extends TestCase
{
    use RefreshDatabase;

    private function proponer(User $tes, float $importe): int
    {
        $e = Empresa::first() ?? Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'Empresa A']);

        return $this->actingAs($tes, 'api')->postJson('/api/pagos-programados', ['empresa_id' => $e->id, 'beneficiario' => 'Proveedor SAC', 'concepto' => 'Factura F001', 'importe' => $importe, 'fecha_programada' => now()->addDays(2)->toDateString()])
            ->assertCreated()->json('id');
    }

    public function test_monto_bajo_se_autoriza_con_una_aprobacion_y_se_paga(): void
    {
        $tes = User::factory()->create(['role' => 'tesoreria']);
        $id = $this->proponer($tes, 2000);

        $this->postJson("/api/pagos-programados/$id/aprobar")->assertForbidden();                     // quien propone no aprueba
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api')->postJson("/api/pagos-programados/$id/aprobar")->assertOk()->assertJsonPath('estado', 'Autorizado');
        $this->actingAs($tes, 'api')->postJson("/api/pagos-programados/$id/pagar", [])->assertUnprocessable();
        $this->postJson("/api/pagos-programados/$id/pagar", ['referencia' => 'OP-123'])->assertOk()->assertJsonPath('estado', 'Pagado');
        $this->putJson("/api/pagos-programados/$id", ['importe' => 1])->assertStatus(409);             // ya no se edita
    }

    public function test_monto_alto_exige_dos_aprobadores_distintos(): void
    {
        $tes = User::factory()->create(['role' => 'tesoreria']);
        $g1 = User::factory()->create(['role' => 'gerencia']);
        $g2 = User::factory()->create(['role' => 'gerencia']);
        $id = $this->proponer($tes, 15000);

        $this->actingAs($g1, 'api')->postJson("/api/pagos-programados/$id/aprobar")->assertOk()->assertJsonPath('estado', 'Primera aprobación');
        $this->postJson("/api/pagos-programados/$id/aprobar")->assertForbidden();                    // la misma persona no aprueba dos veces
        $this->actingAs($tes, 'api')->postJson("/api/pagos-programados/$id/pagar", ['referencia' => 'X'])->assertStatus(409);   // aún no autorizado
        $this->actingAs($g2, 'api')->postJson("/api/pagos-programados/$id/aprobar")->assertOk()->assertJsonPath('estado', 'Autorizado');
        $this->assertSame($g1->id, PagoProgramado::find($id)->aprobado_1_por);
        $this->assertSame($g2->id, PagoProgramado::find($id)->aprobado_2_por);
    }

    public function test_rechazo_pide_motivo_y_tesoreria_no_aprueba(): void
    {
        $tes = User::factory()->create(['role' => 'tesoreria']);
        $id = $this->proponer($tes, 500);
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api')->postJson("/api/pagos-programados/$id/aprobar")->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $this->postJson("/api/pagos-programados/$id/rechazar", ['motivo' => 'corto'])->assertUnprocessable();
        $this->postJson("/api/pagos-programados/$id/rechazar", ['motivo' => 'Falta la factura del proveedor'])->assertOk()->assertJsonPath('estado', 'Rechazado');
        $this->postJson("/api/pagos-programados/$id/aprobar")->assertStatus(409);
    }

    public function test_listado_resume_por_estado(): void
    {
        $tes = User::factory()->create(['role' => 'tesoreria']);
        $this->proponer($tes, 700);
        $r = $this->getJson('/api/pagos-programados')->assertOk()->json();
        $this->assertEquals(700, $r['resumen']['por_aprobar']);
        $this->assertCount(1, $r['pagos']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Flujo común de seis estados y motor de alertas con responsable, fecha límite, evidencia y validación de Gerencia. */
class FlujoEstadosAlertasTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol, ?User $u = null): static
    {
        return $this->actingAs($u ?? User::factory()->create(['role' => $rol]), 'api');
    }

    private function registro(User $reg): int
    {
        $e = Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'E1']);

        return $this->como('tesoreria', $reg)->postJson('/api/flujos', [
            'empresa_id' => $e->id, 'periodo' => '2026-11', 'entrada_salida' => 'Entrada', 'categoria' => 'Ventas', 'importe' => 500,
        ])->assertCreated()->json('id');
    }

    public function test_ciclo_completo_con_observacion(): void
    {
        $reg = User::factory()->create(['role' => 'tesoreria']);
        $id = $this->registro($reg);

        $this->como('tesoreria', $reg)->postJson("/api/flujos/$id/enviar")->assertOk()->assertJsonPath('estado', 'En revisión');
        $this->como('tesoreria', $reg)->putJson("/api/flujos/$id", ['importe' => 1])->assertStatus(409);       // en revisión no se edita
        $this->como('gerencia')->postJson("/api/flujos/$id/observar", ['comentario' => 'corto'])->assertStatus(422);
        $this->como('gerencia')->postJson("/api/flujos/$id/observar", ['comentario' => 'Falta el sustento del cobro'])
            ->assertOk()->assertJsonPath('estado', 'Observado');

        $a = Alerta::where('origen_recurso', 'flujos')->where('origen_id', $id)->firstOrFail();
        $this->assertSame('OBS', $a->tipo);
        $this->assertSame($reg->id, $a->responsable_id);
        $this->assertNotNull($a->fecha_limite);

        $this->como('tesoreria', $reg)->putJson("/api/flujos/$id", ['importe' => 600])->assertOk();               // observado sí se edita
        $this->como('gerencia')->postJson("/api/flujos/$id/validar")->assertStatus(409);                          // observado no se valida
        $this->como('tesoreria', $reg)->postJson("/api/flujos/$id/enviar")->assertOk()->assertJsonPath('estado', 'En revisión');
        $this->assertSame('Con evidencia', $a->fresh()->estado);                                                  // subsanar regulariza la alerta

        $this->como('gerencia')->postJson("/api/flujos/$id/aprobar")->assertOk()->assertJsonPath('estado', 'Aprobado');
        $this->assertSame('Cerrada', $a->fresh()->estado);
        $this->como('gerencia')->postJson("/api/flujos/$id/validar")->assertOk()->assertJsonPath('estado', 'Validado');
        $this->como('gerencia')->postJson("/api/flujos/$id/cerrar")->assertOk()->assertJsonPath('estado', 'Cerrado');
        $this->como('tesoreria', $reg)->deleteJson("/api/flujos/$id")->assertStatus(409);
        $this->como('gerencia')->postJson("/api/flujos/$id/reabrir", ['motivo' => 'Corregir el periodo del cobro'])->assertOk()->assertJsonPath('estado', 'Registrado');
    }

    public function test_quien_registra_no_revisa_lo_suyo_ni_sin_permiso(): void
    {
        $g = User::factory()->create(['role' => 'gerencia']);
        $e = Empresa::forceCreate(['ruc' => '20100000002', 'razon_social' => 'E2']);
        $id = $this->como('gerencia', $g)->postJson('/api/flujos', ['empresa_id' => $e->id, 'periodo' => '2026-11', 'entrada_salida' => 'Salida', 'categoria' => 'Ventas', 'importe' => 5])->assertCreated()->json('id');
        $this->como('gerencia', $g)->postJson("/api/flujos/$id/enviar")->assertOk();
        $this->como('gerencia', $g)->postJson("/api/flujos/$id/aprobar")->assertForbidden();
        $this->como('gerencia', $g)->postJson("/api/flujos/$id/observar", ['comentario' => 'Observación de prueba'])->assertForbidden();
        $this->como('tesoreria')->postJson("/api/flujos/$id/aprobar")->assertForbidden();                       // tesorería no tiene «aprobar»
        $this->como('gerencia')->postJson("/api/flujos/$id/cerrar")->assertStatus(409);                         // no está Validado
    }

    public function test_alerta_se_asigna_regulariza_con_evidencia_y_gerencia_valida_o_rechaza(): void
    {
        Storage::fake('local');
        $tes = User::factory()->create(['role' => 'tesoreria']);
        $a = $this->como('gerencia')->postJson('/api/alertas', ['titulo' => 'Cobro sin cuenta receptora', 'prioridad' => 'Alta', 'ntv' => 'NTV-1'])->assertCreated()->json();
        $this->como('gerencia')->putJson("/api/alertas/{$a['id']}/asignar", ['responsable_id' => $tes->id, 'fecha_limite' => '2026-12-31'])->assertOk();

        $this->como('tesoreria', $tes)->postJson("/api/alertas/{$a['id']}/regularizar", ['referencia_evidencia' => 'Voucher 123'])->assertStatus(422);   // sin archivo
        $this->como('tesoreria', $tes)->post("/api/alertas/{$a['id']}/sustento", ['archivo' => UploadedFile::fake()->create('voucher.pdf', 20, 'application/pdf')])->assertOk();
        $this->como('tesoreria', $tes)->postJson("/api/alertas/{$a['id']}/regularizar", ['referencia_evidencia' => 'Voucher 123'])->assertOk()->assertJsonPath('estado', 'Con evidencia');
        $this->como('tesoreria', $tes)->postJson("/api/alertas/{$a['id']}/validar")->assertForbidden();         // valida Gerencia
        $this->como('gerencia')->postJson("/api/alertas/{$a['id']}/rechazar", ['motivo' => 'El voucher es ilegible'])->assertOk()->assertJsonPath('estado', 'Abierta');
        $this->como('tesoreria', $tes)->postJson("/api/alertas/{$a['id']}/regularizar", ['referencia_evidencia' => 'Voucher 124', 'sin_archivo' => true])->assertOk();
        $this->como('gerencia')->postJson("/api/alertas/{$a['id']}/validar")->assertOk()->assertJsonPath('estado', 'Cerrada');
        $this->como('gerencia')->putJson("/api/alertas/{$a['id']}/asignar", ['prioridad' => 'Baja'])->assertStatus(409);

        $lista = $this->como('tesoreria', $tes)->getJson('/api/alertas?mias=1')->assertOk()->json();
        $this->assertSame(1, $lista['resumen']['cerradas']);
        $this->assertNotEmpty($this->como('gerencia')->getJson('/api/alertas/responsables')->assertOk()->json());
    }

    public function test_alerta_vencida_y_alcance(): void
    {
        $e1 = Empresa::forceCreate(['ruc' => '20100000003', 'razon_social' => 'E3']);
        $e2 = Empresa::forceCreate(['ruc' => '20100000004', 'razon_social' => 'E4']);
        $u = User::factory()->create(['role' => 'tesoreria']);
        $u->empresasAsignadas()->attach($e1->id);
        $g = $this->como('gerencia');
        $g->postJson('/api/alertas', ['titulo' => 'De E3', 'prioridad' => 'Media', 'empresa_id' => $e1->id, 'fecha_limite' => '2020-01-01'])->assertCreated();
        $g->postJson('/api/alertas', ['titulo' => 'De E4', 'prioridad' => 'Media', 'empresa_id' => $e2->id])->assertCreated();
        $r = $this->como('tesoreria', $u)->getJson('/api/alertas')->assertOk()->json();
        $this->assertCount(1, $r['data']);
        $this->assertSame(1, $r['resumen']['vencidas']);
        $this->como('tesoreria', $u)->getJson('/api/alertas?vencidas=1')->assertOk()->assertJsonCount(1, 'data');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Planes de acción: estados del plan, avance declarado, observación y cumplimiento por responsable. */
class PlanesAccionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-21');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function plan(array $extra = []): Alerta
    {
        $a = new Alerta;
        $a->forceFill($extra + ['tipo' => 'MAN', 'titulo' => 'Regularizar sustento', 'prioridad' => 'Media', 'estado' => 'Abierta', 'fecha_limite' => '2027-01-31']);
        $a->save();

        return $a;
    }

    private function gerencia(): User
    {
        return tap(User::factory()->create(['role' => 'gerencia']), fn ($u) => $this->actingAs($u, 'api'));
    }

    public function test_el_estado_del_plan_sigue_el_ciclo_completo(): void
    {
        $u = $this->gerencia();
        $id = $this->plan(['responsable_id' => $u->id])->id;

        $this->getJson('/api/alertas')->assertJsonPath('data.0.estado_plan', 'Pendiente');
        $this->putJson("/api/alertas/$id/avance", ['avance' => 40, 'comentarios' => 'En proceso'])->assertOk()->assertJsonPath('estado_plan', 'En ejecución')->assertJsonPath('avance', 40);
        $this->postJson("/api/alertas/$id/regularizar", ['referencia_evidencia' => 'Voucher 123', 'sin_archivo' => true])->assertOk()->assertJsonPath('estado_plan', 'En revisión')->assertJsonPath('avance', 100);
        $this->postJson("/api/alertas/$id/rechazar", ['motivo' => 'La evidencia no corresponde'])->assertOk()->assertJsonPath('estado_plan', 'Observado');
        $this->postJson("/api/alertas/$id/regularizar", ['referencia_evidencia' => 'Voucher 456', 'sin_archivo' => true])->assertOk()->assertJsonPath('estado_plan', 'Subsanado');
        $this->postJson("/api/alertas/$id/validar")->assertOk()->assertJsonPath('estado_plan', 'Validado');
        $this->putJson("/api/alertas/$id/avance", ['avance' => 10])->assertStatus(409);
    }

    public function test_lo_vencido_se_muestra_como_vencido_salvo_que_este_validado(): void
    {
        $this->gerencia();
        $vencida = $this->plan(['fecha_limite' => '2026-12-01', 'avance' => 30]);
        $this->plan(['fecha_limite' => '2026-12-01', 'estado' => 'Cerrada']);

        $r = $this->getJson('/api/alertas')->assertOk();
        $r->assertJsonPath('resumen.plan.Vencido', 1)->assertJsonPath('resumen.plan.Validado', 1)->assertJsonPath('resumen.plan.Pendiente', 0)->assertJsonPath('resumen.plan.En ejecución', 0);
        $this->getJson('/api/alertas?estado_plan=Vencido')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $vencida->id)->assertJsonPath('data.0.estado_plan', 'Vencido');
    }

    public function test_el_avance_se_valida_y_la_prioridad_critica_existe(): void
    {
        $this->gerencia();
        $id = $this->plan()->id;

        $this->putJson("/api/alertas/$id/avance", ['avance' => 150])->assertStatus(422)->assertJsonValidationErrors('avance');
        $this->postJson('/api/alertas', ['titulo' => 'Urgente', 'prioridad' => 'Crítica'])->assertCreated()->assertJsonPath('prioridad', 'Crítica');
        $this->postJson('/api/alertas', ['titulo' => 'Otra', 'prioridad' => 'Urgentísima'])->assertStatus(422);
    }

    public function test_cumplimiento_por_responsable(): void
    {
        $u = $this->gerencia();
        $otro = User::factory()->create(['role' => 'tesoreria', 'name' => 'Sharon']);
        $this->plan(['responsable_id' => $otro->id, 'estado' => 'Cerrada']);
        $this->plan(['responsable_id' => $otro->id, 'fecha_limite' => '2026-12-01']);
        $this->plan(['responsable_id' => $u->id]);

        $porR = collect($this->getJson('/api/alertas')->json('resumen.por_responsable'));
        $s = $porR->firstWhere('responsable', 'Sharon');
        $this->assertSame(2, $s['asignadas']);
        $this->assertSame(1, $s['validadas']);
        $this->assertSame(1, $s['vencidas']);
        $this->assertEquals(50, $s['cumplimiento']);
    }
}

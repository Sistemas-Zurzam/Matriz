<?php

namespace Tests\Feature;

use App\Models\ChecklistLegal;
use App\Models\Empresa;
use App\Models\ExpedienteLegal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Legal y contingencias: expedientes, plazos y checklist de cumplimiento. */
class LegalTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function empresa(): Empresa
    {
        return Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'LIVEX SAC']);
    }

    private function expediente(Empresa $e, array $datos = []): ExpedienteLegal
    {
        return ExpedienteLegal::forceCreate($datos + ['codigo_expediente' => 'EXP-'.random_int(1000, 9999), 'empresa_id' => $e->id, 'tipo_caso' => 'Demanda', 'estado_expediente' => 'Abierto', 'probabilidad' => 'Por evaluar', 'estado' => 'Registrado']);
    }

    private function comoLegal(): User
    {
        return tap(User::factory()->create(['role' => 'legal']), fn ($u) => $this->actingAs($u, 'api'));
    }

    public function test_legal_registra_un_expediente_y_el_codigo_no_se_repite(): void
    {
        $e = $this->empresa();
        $this->comoLegal();
        $d = ['codigo_expediente' => 'EXP-1', 'empresa_id' => $e->id, 'tipo_caso' => 'Demanda', 'estado_expediente' => 'Abierto', 'probabilidad' => 'Por evaluar'];

        $this->postJson('/api/legal', $d)->assertCreated();
        $this->postJson('/api/legal', $d)->assertStatus(422)->assertJsonValidationErrors('codigo_expediente');
        $this->postJson('/api/legal', ['tipo_caso' => 'Otro'] + $d)->assertStatus(422);
    }

    public function test_resumen_de_expedientes_abiertos_plazos_y_sin_asumir_cero(): void
    {
        Carbon::setTestNow('2026-12-17');
        $e = $this->empresa();
        $this->expediente($e, ['impacto' => 10000, 'provision_contable' => 4000, 'probabilidad' => 'Probable', 'plazo' => '2026-12-10', 'actuacion' => 'Contestar']);
        $this->expediente($e, ['plazo' => '2027-01-05']);
        $this->expediente($e, ['impacto' => 99999, 'estado_expediente' => 'Cerrado', 'plazo' => '2026-12-01']);
        $this->expediente($e, ['plazo' => '2028-01-01']);
        $this->comoLegal();

        $this->getJson('/api/legal/resumen')->assertOk()
            ->assertJsonPath('abiertos', 3)->assertJsonPath('impacto', 10000)->assertJsonPath('sin_impacto', 2)
            ->assertJsonPath('provisionado', 4000)->assertJsonPath('sin_evaluar', 2)
            ->assertJsonCount(2, 'plazos')->assertJsonPath('plazos.0.dias', -7)->assertJsonPath('plazos.0.actuacion', 'Contestar');
    }

    public function test_el_checklist_empieza_por_revisar_y_solo_quien_edita_responde(): void
    {
        $e = $this->empresa();
        $req = ChecklistLegal::REQUISITOS[0];
        $this->comoLegal();

        $this->putJson('/api/legal/checklist', ['empresa_id' => $e->id, 'requisito' => $req, 'respuesta' => 'No cumple'])->assertOk();
        $this->putJson('/api/legal/checklist', ['empresa_id' => $e->id, 'requisito' => $req, 'respuesta' => 'Quizá'])->assertStatus(422);
        $r = $this->getJson('/api/legal/resumen')->assertOk();
        $r->assertJsonPath('checklist.requisitos.0.respuestas.'.$e->id, 'No cumple')->assertJsonPath('checklist.requisitos.1.respuestas.'.$e->id, 'Por revisar');

        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->putJson('/api/legal/checklist', ['empresa_id' => $e->id, 'requisito' => $req, 'respuesta' => 'Cumple'])->assertForbidden();
        $this->getJson('/api/legal/resumen')->assertForbidden();
        $this->assertSame('No cumple', ChecklistLegal::first()->respuesta);
    }
}

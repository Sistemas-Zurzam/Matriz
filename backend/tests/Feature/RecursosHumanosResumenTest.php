<?php

namespace Tests\Feature;

use App\Models\Dotacion;
use App\Models\Empresa;
use App\Models\ItemCatalogo;
use App\Models\RhObligacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Resumen agregado de Recursos Humanos: costos por empresa, departamento y modalidad, y obligaciones laborales. */
class RecursosHumanosResumenTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function dotacion(Empresa $e, string $periodo, string $modalidad, int $personas, array $importes = []): void
    {
        $dep = ItemCatalogo::firstOrCreate(['tipo' => 'departamento', 'nombre' => 'Operaciones']);
        Dotacion::forceCreate(['empresa_id' => $e->id, 'periodo' => $periodo, 'area_id' => $dep->id, 'modalidad' => $modalidad, 'personas' => $personas, 'estado' => 'Registrado']
            + $importes + ['remuneracion' => 1000, 'aportes' => 100, 'provision' => 200, 'otros' => 0]);
    }

    public function test_resume_costos_personas_y_filas_incompletas_sin_asumir_cero(): void
    {
        $e = Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'LIVEX SAC']);
        $this->dotacion($e, '2026-10', 'Planilla', 3);
        $this->dotacion($e, '2026-11', 'Planilla', 4);
        $this->dotacion($e, '2026-11', 'Honorarios', 2, ['aportes' => null]);
        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');

        $r = $this->getJson('/api/recursos-humanos/resumen?anio=2026')->assertOk();
        $r->assertJsonPath('ultimo_periodo', '2026-11')
            ->assertJsonPath('totales.costo', 2600)
            ->assertJsonPath('totales.incompletas', 1)
            ->assertJsonPath('totales.personas', 6)
            ->assertJsonPath('totales.planilla', 4)
            ->assertJsonPath('totales.terceros', 2)
            ->assertJsonPath('estado', 'Preliminar')
            ->assertJsonPath('por_empresa.0.grupo', 'LIVEX SAC')
            ->assertJsonPath('por_departamento.0.grupo', 'Operaciones')
            ->assertJsonCount(2, 'mensual');
        $this->getJson('/api/recursos-humanos/resumen?anio=2026&mes=10')->assertJsonPath('totales.costo', 1300)->assertJsonPath('totales.personas', 3);
    }

    public function test_lista_obligaciones_criticas_y_proximas_pero_no_las_atendidas(): void
    {
        Carbon::setTestNow('2026-12-17');
        $e = Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'LIVEX SAC']);
        $base = ['empresa_id' => $e->id, 'categoria' => 'CTS', 'estado' => 'Registrado'];
        RhObligacion::forceCreate($base + ['caso' => 'CTS noviembre', 'vencimiento' => '2026-12-10', 'prioridad' => 'Alta', 'estado_caso' => 'Pendiente']);
        RhObligacion::forceCreate($base + ['caso' => 'Reclamo', 'prioridad' => 'Crítica']);
        RhObligacion::forceCreate($base + ['caso' => 'Atendida', 'vencimiento' => '2026-12-10', 'estado_caso' => 'Atendido']);
        RhObligacion::forceCreate($base + ['caso' => 'Lejana', 'vencimiento' => '2027-12-10', 'prioridad' => 'Baja']);
        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');

        $r = $this->getJson('/api/recursos-humanos/resumen?anio=2026')->assertOk();
        $r->assertJsonPath('obligaciones.pendientes', 3)->assertJsonPath('obligaciones.criticas', 1)->assertJsonCount(2, 'obligaciones.lista')
            ->assertJsonPath('obligaciones.lista.0.caso', 'CTS noviembre')->assertJsonPath('obligaciones.lista.0.dias', -7);
    }

    public function test_tesoreria_no_accede_al_resumen(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->getJson('/api/recursos-humanos/resumen')->assertForbidden();
    }
}

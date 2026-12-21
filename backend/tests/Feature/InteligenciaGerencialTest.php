<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\ContabResultado;
use App\Models\Empresa;
use App\Models\OperacionVinculada;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Inteligencia gerencial: hallazgos calculados con datos registrados, solo para Gerencia, y plan de acción sin duplicados. */
class InteligenciaGerencialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-17');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function res(Empresa $e, string $periodo, string $clasif, float $importe, string $cuenta = '70', string $concepto = 'x', ?string $sustento = 'doc'): void
    {
        ContabResultado::forceCreate(['empresa_id' => $e->id, 'periodo' => $periodo, 'cuenta_contable' => $cuenta, 'concepto_contable' => $concepto, 'clasificacion' => $clasif, 'importe_sin_igv' => $importe, 'estado' => 'Registrado', 'sustento' => $sustento]);
    }

    public function test_detecta_alza_de_gasto_y_perdidas_recurrentes_sin_contar_meses_incompletos(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $e = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
        foreach (['2026-06', '2026-07', '2026-08', '2026-09'] as $p) {
            $this->res($e, $p, 'Ingreso', 1000);
            $this->res($e, $p, 'Gasto operativo', 1500, '62', 'Sueldos');
        }
        $this->res($e, '2026-10', 'Ingreso', 1000);
        $this->res($e, '2026-10', 'Gasto operativo', 2000, '63', 'Alquiler');      // sin cuenta 62: mes incompleto
        $this->res($e, '2026-11', 'Ingreso', 1000);
        $this->res($e, '2026-11', 'Gasto operativo', 1500, '62', 'Sueldos');
        $this->res($e, '2026-11', 'Gasto operativo', 3000, '63', 'Alquiler');

        $r = $this->getJson('/api/inteligencia')->assertOk();
        $problemas = collect($r->json('data'))->pluck('problema');
        $this->assertTrue($problemas->contains('Pérdidas recurrentes'));
        $perd = collect($r->json('data'))->firstWhere('problema', 'Pérdidas recurrentes');
        $this->assertSame('Crítica', $perd['prioridad']);
        $this->assertStringContainsString('5 de los últimos 5 meses con datos completos', $perd['datos']);
        $r->assertJsonPath('resumen.por_prioridad.Crítica', 1);
    }

    public function test_hallazgos_de_sustento_y_vinculadas_sin_contrato(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $a = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
        $b = Empresa::forceCreate(['ruc' => '20100000025', 'razon_social' => 'ZAZU SAC']);
        $this->res($a, '2026-11', 'Gasto operativo', 800, '63', 'Servicios', null);
        OperacionVinculada::forceCreate(['periodo' => '2026-11', 'empresa_origen_id' => $a->id, 'empresa_destino_id' => $b->id, 'tipo' => 'Servicio', 'servicio' => 'Gestión', 'base_imponible' => 500, 'estado' => 'Registrado']);

        $d = collect($this->getJson('/api/inteligencia')->assertOk()->json('data'));
        $this->assertSame(800.0, (float) $d->firstWhere('problema', 'Gastos sin comprobante o sustento')['impacto']);
        $this->assertSame(500.0, (float) $d->firstWhere('problema', 'Operaciones vinculadas sin contrato')['impacto']);
    }

    public function test_crear_plan_no_duplica_y_queda_registrado_como_alerta(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $e = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
        $this->res($e, '2026-11', 'Gasto operativo', 800, '63', 'Servicios', null);

        $clave = $this->getJson('/api/inteligencia')->json('data.0.clave');
        $this->postJson('/api/inteligencia/plan', ['clave' => $clave])->assertCreated()->assertJsonPath('prioridad', 'Alta');
        $this->postJson('/api/inteligencia/plan', ['clave' => $clave])->assertCreated();
        $this->assertSame(1, Alerta::where('tipo', 'INT')->count());
        $this->assertTrue($this->getJson('/api/inteligencia')->json('data.0.plan_creado'));
        $this->postJson('/api/inteligencia/plan', ['clave' => 'no-existe'])->assertNotFound();
    }

    public function test_solo_gerencia_accede(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api');
        $this->getJson('/api/inteligencia')->assertForbidden();
        $this->postJson('/api/inteligencia/plan', ['clave' => 'x'])->assertForbidden();
    }
}

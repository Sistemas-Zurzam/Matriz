<?php

namespace Tests\Feature;

use App\Models\ContabBalance;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Situación financiera: activo, pasivo, patrimonio, cuadre y endeudamiento por empresa, y el grupo sin saldos entre vinculadas. */
class SituacionFinancieraTest extends TestCase
{
    use RefreshDatabase;

    private function saldo(Empresa $e, string $grupo, float $importe, bool $vinculada = false, string $fecha = '2026-11-30', string $estado = 'Validado'): void
    {
        (new ContabBalance)->forceFill(['empresa_id' => $e->id, 'fecha_corte' => $fecha, 'cuenta_contable' => '10', 'concepto_contable' => 'x', 'grupo_contable' => $grupo,
            'vinculada' => $vinculada, 'importe_saldo' => $importe, 'estado' => $estado])->save();
    }

    /** @return array{0: Empresa, 1: Empresa, 2: Empresa} */
    private function grupo(): array
    {
        return [Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'LIVEX SAC']), Empresa::forceCreate(['ruc' => '20100000002', 'razon_social' => 'TEXAJO SAC']), Empresa::forceCreate(['ruc' => '20100000003', 'razon_social' => 'IMPORT SAC'])];
    }

    public function test_calcula_cuadre_endeudamiento_y_grupo_sin_saldos_entre_vinculadas(): void
    {
        [$livex, $texajo] = $this->grupo();
        $this->saldo($livex, 'Activo', 1000);
        $this->saldo($livex, 'Pasivo', 400, true);          // debe 400 a TEXAJO
        $this->saldo($livex, 'Pasivo', 100);
        $this->saldo($livex, 'Patrimonio', 500);
        $this->saldo($texajo, 'Activo', 400, true);         // le cobra 400 a LIVEX
        $this->saldo($texajo, 'Activo', 200);
        $this->saldo($texajo, 'Pasivo', 150);
        $this->saldo($texajo, 'Patrimonio', 450);
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $r = $this->getJson('/api/contabilidad/situacion-financiera?fecha=2026-11-30')->assertOk();
        $lv = collect($r->json('columnas'))->firstWhere('nombre', 'LIVEX SAC');
        $this->assertEquals(0, $lv['cuadre']);
        $this->assertEquals(50, $lv['endeudamiento']);
        $this->assertEquals(-400, $r->json('eliminaciones.activo'));
        $this->assertEquals(-400, $r->json('eliminaciones.pasivo'));
        $this->assertEquals(1200, $r->json('grupo.activo'));       // 1000 + 600 − 400 de lo que se cobran entre sí
        $this->assertEquals(250, $r->json('grupo.pasivo'));
        $this->assertEquals(0, $r->json('grupo.cuadre'));
        $this->assertEquals(950, $r->json('grupo.patrimonio'));
        $this->assertSame([], $r->json('avisos'));
    }

    public function test_avisa_cuando_una_empresa_no_cuadra_o_los_saldos_internos_difieren(): void
    {
        [$livex, $texajo, $import] = $this->grupo();
        $this->saldo($livex, 'Activo', 1000);
        $this->saldo($livex, 'Pasivo', 300, true);
        $this->saldo($livex, 'Patrimonio', 600);                    // faltan 100: no cuadra
        $this->saldo($texajo, 'Activo', 250, true, estado: 'Registrado');   // 250 frente a los 300 de LIVEX
        $this->saldo($texajo, 'Patrimonio', 250);
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $r = $this->getJson('/api/contabilidad/situacion-financiera?fecha=2026-11-30')->assertOk();
        $avisos = implode(' ', $r->json('avisos'));
        $this->assertStringContainsString('LIVEX SAC no cuadra', $avisos);
        $this->assertStringContainsString('conciliar los saldos internos', $avisos);
        $estados = collect($r->json('columnas'))->pluck('estado', 'nombre');
        $this->assertSame('Revisado', $estados['LIVEX SAC']);
        $this->assertSame('Preliminar', $estados['TEXAJO SAC']);
        $this->assertSame('Sin datos', $estados['IMPORT SAC']);
        $this->assertSame('Preliminar', $r->json('grupo.estado'));
    }

    public function test_usa_el_ultimo_corte_por_defecto_y_lista_los_cortes(): void
    {
        [$livex] = $this->grupo();
        $this->saldo($livex, 'Activo', 100, fecha: '2025-12-31');
        $this->saldo($livex, 'Activo', 900, fecha: '2026-11-30');
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');

        $r = $this->getJson('/api/contabilidad/situacion-financiera')->assertOk();
        $this->assertSame('2026-11-30', $r->json('fecha'));
        $this->assertSame(['2026-11-30', '2025-12-31'], $r->json('cortes'));
        $this->assertEquals(900, collect($r->json('columnas'))->firstWhere('nombre', 'LIVEX SAC')['activo']);
        $this->assertEquals(100, collect($this->getJson('/api/contabilidad/situacion-financiera?fecha=2025-12-31')->json('columnas'))->firstWhere('nombre', 'LIVEX SAC')['activo']);
    }

    public function test_respeta_permisos_y_alcance(): void
    {
        [$livex, $texajo] = $this->grupo();
        $this->saldo($livex, 'Activo', 100);
        $this->saldo($texajo, 'Activo', 70);
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api')->getJson('/api/contabilidad/situacion-financiera')->assertForbidden();

        $conta = User::factory()->create(['role' => 'contabilidad']);
        $conta->empresasAsignadas()->attach($livex->id);
        $r = $this->actingAs($conta, 'api')->getJson('/api/contabilidad/situacion-financiera')->assertOk();
        $this->assertSame(['LIVEX SAC'], collect($r->json('columnas'))->pluck('nombre')->all());
        $this->getJson("/api/contabilidad/situacion-financiera?empresa_id={$texajo->id}")->assertForbidden();
        $this->getJson('/api/contabilidad/situacion-financiera?fecha=hoy')->assertUnprocessable();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Banco;
use App\Models\Cuenta;
use App\Models\Empresa;
use App\Models\SaldoDiario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Tesorería T1: cuentas y cierre de caja diario. */
class CierreCajaTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol, array $extra = []): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol] + $extra), 'api');
    }

    private function empresa(string $ruc = '20100000001'): Empresa
    {
        return Empresa::forceCreate(['ruc' => $ruc, 'razon_social' => "EMPRESA $ruc"]);
    }

    private function cuenta(Empresa $e, string $nombre, string $tipo = 'Banco', string $moneda = 'PEN', bool $activa = true): Cuenta
    {
        return Cuenta::forceCreate(['empresa_id' => $e->id, 'nombre' => $nombre, 'moneda' => $moneda, 'tipo_saldo' => $tipo, 'activa' => $activa]);
    }

    public function test_tesoreria_crea_cuentas_y_registra_saldos_por_lote(): void
    {
        $e = $this->empresa();
        $t = $this->como('tesoreria');
        $t->postJson('/api/cuentas', ['empresa_id' => $e->id, 'nombre' => 'BCP 1234', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco'])->assertCreated();
        $t->postJson('/api/cuentas', ['empresa_id' => $e->id, 'nombre' => 'BCP 1234', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco'])->assertStatus(422);   // nombre repetido
        $t->postJson('/api/cuentas', ['empresa_id' => $e->id, 'nombre' => 'X', 'moneda' => 'EUR', 'tipo_saldo' => 'Banco'])->assertStatus(422);
        $a = Cuenta::first();
        $b = $this->cuenta($e, 'Caja', 'Efectivo');
        $r = $t->postJson('/api/cierre-caja/saldos', ['fecha' => '2026-12-10', 'saldos' => [['cuenta_id' => $a->id, 'saldo' => 1500.5], ['cuenta_id' => $b->id, 'saldo' => '']]])->assertOk();
        $this->assertSame(1, $r->json('creados'));
        $this->assertSame(1, SaldoDiario::count());                            // el saldo vacío no se guarda: no se asume cero
        $r = $t->postJson('/api/cierre-caja/saldos', ['fecha' => '2026-12-10', 'saldos' => [['cuenta_id' => $a->id, 'saldo' => 1600]]])->assertOk();
        $this->assertSame(1, $r->json('actualizados'));
        $this->assertEquals('1600.00', SaldoDiario::first()->saldo_cierre);
        $t->postJson('/api/cierre-caja/saldos', ['fecha' => '2999-01-01', 'saldos' => [['cuenta_id' => $a->id, 'saldo' => 1]]])->assertStatus(422);   // no hay cierre futuro
    }

    public function test_resumen_separa_monedas_marca_cuentas_sin_saldo_y_calcula_variacion(): void
    {
        $e = $this->empresa();
        $bcp = $this->cuenta($e, 'BCP', 'Banco');
        $caja = $this->cuenta($e, 'Caja', 'Efectivo');
        $usd = $this->cuenta($e, 'BBVA USD', 'Banco', 'USD');
        $this->cuenta($e, 'Cerrada', 'Banco', 'PEN', false);                   // inactiva sin saldo: no cuenta como faltante
        $t = $this->como('tesoreria');
        $t->postJson('/api/cierre-caja/saldos', ['fecha' => '2026-12-09', 'saldos' => [['cuenta_id' => $bcp->id, 'saldo' => 1000], ['cuenta_id' => $caja->id, 'saldo' => 200], ['cuenta_id' => $usd->id, 'saldo' => 50]]])->assertOk();
        $t->postJson('/api/cierre-caja/saldos', ['fecha' => '2026-12-10', 'saldos' => [['cuenta_id' => $bcp->id, 'saldo' => 1300], ['cuenta_id' => $usd->id, 'saldo' => 80]]])->assertOk();

        $d = $t->getJson('/api/cierre-caja?fecha=2026-12-10')->assertOk()->json();
        $this->assertEquals(1300.0, $d['total_soles']);                          // la caja sin saldo no suma como cero
        $this->assertEquals(80.0, $d['total_dolares']);
        $this->assertSame('Incompleto', $d['estado']);
        $this->assertSame(['Caja'], array_column($d['sin_saldo'], 'nombre'));
        $this->assertSame('2026-12-09', $d['fecha_anterior']);
        $this->assertEquals(300.0, $d['variacion']);
        $this->assertFalse($d['variacion_completa']);
        $this->assertSame(['2026-12-10', '2026-12-09'], $d['fechas']);
        $this->assertEquals([1200.0, 1300.0], array_column($d['serie'], 'total'));
        // Sin fecha: el último cierre.
        $this->assertSame('2026-12-10', $t->getJson('/api/cierre-caja')->json('fecha'));
        // Un día sin nada.
        $this->assertSame('Sin registrar', $t->getJson('/api/cierre-caja?fecha=2026-12-11')->json('estado'));
    }

    public function test_validar_cierre_exige_permiso_y_no_valida_lo_propio(): void
    {
        $e = $this->empresa();
        $c1 = $this->cuenta($e, 'BCP');
        $c2 = $this->cuenta($e, 'BBVA');
        $t = $this->como('tesoreria');
        $t->postJson('/api/cierre-caja/saldos', ['fecha' => '2026-12-10', 'saldos' => [['cuenta_id' => $c1->id, 'saldo' => 10], ['cuenta_id' => $c2->id, 'saldo' => 20]]])->assertOk();
        $t->postJson('/api/cierre-caja/validar', ['fecha' => '2026-12-10'])->assertForbidden();   // tesorería no tiene «validar»

        $g = $this->como('gerencia');
        $this->assertSame(2, $g->postJson('/api/cierre-caja/validar', ['fecha' => '2026-12-10'])->assertOk()->json('validados'));
        $this->assertSame('Validado', $g->getJson('/api/cierre-caja?fecha=2026-12-10')->json('estado'));
        // Validado: no se corrige ni se elimina.
        $r = $t->postJson('/api/cierre-caja/saldos', ['fecha' => '2026-12-10', 'saldos' => [['cuenta_id' => $c1->id, 'saldo' => 999]]])->assertOk();
        $this->assertCount(1, $r->json('omitidos'));
        $this->assertEquals('10.00', SaldoDiario::where('cuenta_id', $c1->id)->first()->saldo_cierre);
        $g->postJson('/api/cierre-caja/reabrir', ['fecha' => '2026-12-10', 'motivo' => 'corto'])->assertStatus(422);
        $this->assertSame(2, $g->postJson('/api/cierre-caja/reabrir', ['fecha' => '2026-12-10', 'motivo' => 'Se corrige un saldo mal digitado'])->json('reabiertos'));
        $this->assertSame('Registrado', $g->getJson('/api/cierre-caja?fecha=2026-12-10')->json('estado'));

        // Lo que registró el propio gerente no lo valida él mismo.
        $g2 = $this->como('gerencia');
        $g2->postJson('/api/cierre-caja/saldos', ['fecha' => '2026-12-11', 'saldos' => [['cuenta_id' => $c1->id, 'saldo' => 5]]])->assertOk();
        $r = $g2->postJson('/api/cierre-caja/validar', ['fecha' => '2026-12-11'])->assertOk();
        $this->assertSame(0, $r->json('validados'));
        $this->assertSame(1, $r->json('propios_sin_validar'));
    }

    public function test_alcance_por_empresa_y_perfil_sin_permiso(): void
    {
        $e1 = $this->empresa('20100000001');
        $e2 = $this->empresa('20100000002');
        $c1 = $this->cuenta($e1, 'BCP');
        $c2 = $this->cuenta($e2, 'BCP');
        $u = User::factory()->create(['role' => 'tesoreria']);
        $u->empresasAsignadas()->attach($e1->id);
        $t = $this->actingAs($u, 'api');
        $t->postJson('/api/cierre-caja/saldos', ['fecha' => '2026-12-10', 'saldos' => [['cuenta_id' => $c2->id, 'saldo' => 1]]])->assertForbidden();
        $t->postJson('/api/cierre-caja/saldos', ['fecha' => '2026-12-10', 'saldos' => [['cuenta_id' => $c1->id, 'saldo' => 1]]])->assertOk();
        $t->getJson('/api/cierre-caja?empresa_id='.$e2->id)->assertForbidden();
        $y = $t->getJson('/api/cierre-caja?fecha=2026-12-10');
        $this->assertSame(200, $y->status(), substr($y->content(), 0, 600));
        $this->assertCount(1, $y->json('cuentas'));
        $x = $t->getJson('/api/cuentas');
        $this->assertSame(200, $x->status(), $x->content());
        $this->assertCount(1, $x->json('data'));
        // RR. HH. no tiene el módulo.
        $this->como('rrhh')->getJson('/api/cierre-caja')->assertForbidden();
        // Un saldo directo solo admite una cuenta de la misma empresa.
        $this->como('gerencia')->postJson('/api/saldos-diarios', ['empresa_id' => $e1->id, 'cuenta_id' => $c2->id, 'fecha' => '2026-12-10', 'saldo_cierre' => 5])->assertStatus(422);
    }

    public function test_la_migracion_crea_cuentas_y_saldos_desde_bancos(): void
    {
        $e = $this->empresa();
        $bancos = Banco::class;
        foreach ([['BCP', '1111', 'PEN', '2026-11-30', 100, 90], ['BCP', '1111', 'PEN', '2026-12-31', null, 80], ['Caja chica', null, 'PEN', '2026-12-31', 40, 40]] as [$b, $u4, $m, $f, $ext, $lib]) {
            $bancos::forceCreate(['empresa_id' => $e->id, 'banco' => $b, 'ultimos4' => $u4, 'moneda' => $m, 'fecha_corte' => $f, 'saldo_extracto' => $ext, 'saldo_libros' => $lib]);
        }
        // Las tablas de T3 dependen de «cuentas»: se deshacen antes y se rehacen después.
        $t1 = 'database/migrations/2026_12_28_000001_cuentas_y_saldos_diarios.php';
        $t3 = 'database/migrations/2026_12_29_000001_movimientos_bancarios.php';
        $t4 = 'database/migrations/2026_12_30_000001_pagos_observados.php';
        $t5 = 'database/migrations/2026_12_31_000001_partidas_conciliacion.php';
        Artisan::call('migrate:rollback', ['--path' => $t5]);
        Artisan::call('migrate:rollback', ['--path' => $t4]);
        Artisan::call('migrate:rollback', ['--path' => $t3]);
        Artisan::call('migrate:rollback', ['--path' => $t1]);
        Artisan::call('migrate', ['--path' => $t1]);
        Artisan::call('migrate', ['--path' => $t3]);
        Artisan::call('migrate', ['--path' => $t4]);
        Artisan::call('migrate', ['--path' => $t5]);
        $this->assertSame(2, Cuenta::count());
        $this->assertSame('Efectivo', Cuenta::where('entidad', 'Caja chica')->first()->tipo_saldo);
        $this->assertSame(2, SaldoDiario::count());                            // el extracto sin dato no genera saldo (ni cero)
    }

    public function test_cierre_pasa_por_revision_observacion_y_validacion(): void
    {
        $e = $this->empresa();
        $bcp = $this->cuenta($e, 'BCP', 'Banco');
        $caja = $this->cuenta($e, 'Caja', 'Efectivo');
        $reg = User::factory()->create(['role' => 'tesoreria']);
        $dia = ['fecha' => '2026-12-10'];
        $actua = fn (string $rol, ?User $u = null) => $this->actingAs($u ?? User::factory()->create(['role' => $rol]), 'api');

        $actua('tesoreria', $reg)->postJson('/api/cierre-caja/saldos', $dia + ['saldos' => [['cuenta_id' => $bcp->id, 'saldo' => 1000]]])->assertOk();
        $actua('tesoreria', $reg)->postJson('/api/cierre-caja/enviar', $dia)->assertStatus(422);              // falta la caja: no se asume cero
        $actua('tesoreria', $reg)->postJson('/api/cierre-caja/saldos', $dia + ['saldos' => [['cuenta_id' => $caja->id, 'saldo' => 50]]])->assertOk();
        $actua('tesoreria', $reg)->postJson('/api/cierre-caja/enviar', $dia)->assertOk()->assertJsonPath('enviados', 2);
        $this->assertSame('En revisión', $actua('tesoreria', $reg)->getJson('/api/cierre-caja?fecha=2026-12-10')->json('estado'));
        $actua('tesoreria', $reg)->postJson('/api/cierre-caja/saldos', $dia + ['saldos' => [['cuenta_id' => $bcp->id, 'saldo' => 1]]])->assertOk()->assertJsonCount(1, 'omitidos');   // en revisión no se edita

        $actua('tesoreria')->postJson('/api/cierre-caja/observar', $dia + ['comentario' => 'Falta confirmar la caja'])->assertForbidden();   // tesorería no revisa
        $g = $actua('gerencia');
        $g->postJson('/api/cierre-caja/observar', $dia + ['comentario' => 'corto'])->assertStatus(422);
        $g->postJson('/api/cierre-caja/observar', $dia + ['comentario' => 'Falta confirmar la caja'])->assertOk()->assertJsonPath('observados', 2);
        $this->assertSame('Observado', $g->getJson('/api/cierre-caja?fecha=2026-12-10')->json('estado'));
        $alerta = Alerta::where('tipo', 'OBS')->firstOrFail();
        $this->assertSame($reg->id, $alerta->responsable_id);
        $actua('gerencia')->postJson('/api/cierre-caja/validar', $dia)->assertOk()->assertJsonPath('validados', 0);             // observado no se valida

        $actua('tesoreria', $reg)->postJson('/api/cierre-caja/saldos', $dia + ['saldos' => [['cuenta_id' => $caja->id, 'saldo' => 60]]])->assertOk()->assertJsonPath('actualizados', 1);
        $actua('tesoreria', $reg)->postJson('/api/cierre-caja/enviar', $dia)->assertOk();
        $this->assertSame('Con evidencia', $alerta->fresh()->estado);
        $actua('gerencia')->postJson('/api/cierre-caja/aprobar', $dia)->assertOk()->assertJsonPath('aprobados', 2);
        $actua('gerencia')->postJson('/api/cierre-caja/validar', $dia)->assertOk()->assertJsonPath('validados', 2);
        $this->assertSame('Cerrada', $alerta->fresh()->estado);
        $this->assertSame('Validado', $actua('gerencia')->getJson('/api/cierre-caja?fecha=2026-12-10')->json('estado'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Banco;
use App\Models\CobroPago;
use App\Models\Cuenta;
use App\Models\Deuda;
use App\Models\Empresa;
use App\Models\Flujo;
use App\Models\MovimientoBancario;
use App\Models\RhObligacion;
use App\Models\SaldoDiario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tesorería T2: tarjetas, alertas, flujo proyectado y gráficos. */
class ResumenTesoreriaTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol]), 'api');
    }

    private function dia(int $n): string
    {
        return now()->addDays($n)->toDateString();
    }

    private function empresa(string $ruc = '20100000017'): Empresa
    {
        return Empresa::forceCreate(['ruc' => $ruc, 'razon_social' => "EMPRESA $ruc"]);
    }

    /** Liquidez: disponible del último corte de Bancos y caja (extracto − fondos restringidos). */
    private function saldo(Empresa $e, float $monto): void
    {
        Banco::forceCreate(['empresa_id' => $e->id, 'fecha_corte' => $this->dia(0), 'banco' => 'BCP', 'ultimos4' => '1234', 'moneda' => 'PEN', 'saldo_extracto' => $monto, 'saldo_libros' => $monto, 'fondos_restringidos' => 0]);
    }

    private function cp(Empresa $e, string $tipo, float $saldo, ?string $vence, bool $vinc = false, string $doc = 'F1', string $contra = 'X'): void
    {
        CobroPago::forceCreate(['empresa_id' => $e->id, 'tipo' => $tipo, 'contraparte' => $contra, 'documento' => $doc, 'saldo' => $saldo, 'fecha_vencimiento' => $vence, 'fecha_corte' => $this->dia(0), 'vinculada' => $vinc]);
    }

    public function test_tarjetas_alertas_y_proyeccion(): void
    {
        $e = $this->empresa();
        $this->saldo($e, 10000);
        $this->cp($e, 'Cobrar', 5000, $this->dia(10), false, 'C1');
        $this->cp($e, 'Cobrar', 700, $this->dia(-5), false, 'C2');            // vencido: no se proyecta
        $this->cp($e, 'Pagar', 8000, $this->dia(20), false, 'P1', 'Prov');
        $this->cp($e, 'Pagar', 8000, $this->dia(20), false, 'P1b', 'Prov');   // mismo proveedor, importe y vencimiento: posible duplicado
        $this->cp($e, 'Pagar', 300, null, false, 'P2');                        // sin vencimiento: se excluye y se avisa
        Deuda::forceCreate(['empresa_id' => $e->id, 'acreedor' => 'Banco', 'capital_pendiente' => 120000, 'tasa' => 12, 'cuota' => 1000, 'proximo_vencimiento' => $this->dia(15), 'cuotas_pendientes' => 2, 'estado_deuda' => 'Atrasado']);
        Deuda::forceCreate(['empresa_id' => $e->id, 'acreedor' => 'Sin tasa', 'capital_pendiente' => 1000]);
        RhObligacion::forceCreate(['empresa_id' => $e->id, 'categoria' => 'CTS', 'caso' => 'CTS', 'monto' => 2000, 'base_importe' => 'Confirmado', 'vencimiento' => $this->dia(5), 'estado_caso' => 'Pendiente']);
        RhObligacion::forceCreate(['empresa_id' => $e->id, 'categoria' => 'CTS', 'caso' => 'Estimada', 'monto' => 9999, 'base_importe' => 'Estimado', 'vencimiento' => $this->dia(5)]);

        $d = $this->como('gerencia')->getJson('/api/tesoreria/resumen')->assertOk()->json();
        $t = $d['tarjetas'];
        $this->assertEquals(10000, $t['liquidez']['total_soles']);
        $this->assertEquals(121000, $t['deuda']['monto']);
        $this->assertEquals(1200, $t['costo_financiero']['monto']);            // 120000 × 12 % / 12; el préstamo sin tasa no suma
        $this->assertSame(1, $t['costo_financiero']['sin_tasa']);
        $this->assertEquals(5700, $t['por_cobrar']['monto']);
        $this->assertEquals(700, $t['por_cobrar']['vencido']);
        $this->assertEquals(16300, $t['por_pagar']['monto']);
        $this->assertEquals(10000 + 5700 - 16300, $t['capital_trabajo']);
        $this->assertNull($t['presupuesto']);

        $tipos = array_column($d['alertas'], 'tipo');
        $this->assertContains('Posible pago duplicado', $tipos);
        $this->assertContains('Deudas atrasadas', $tipos);
        $this->assertContains('Datos incompletos', $tipos);

        $p = $d['proyeccion'];
        $this->assertTrue($p['es_proyeccion']);
        // 30 días: +5000 cobro, −16000 pagos, −1000 cuota (la segunda cae ~día 45), −2000 CTS.
        $h30 = $p['horizontes']['30'];
        $this->assertEquals(5000, $h30['entradas']);
        $this->assertEquals(16000 + 1000 + 2000, $h30['salidas']);
        $this->assertEquals(10000 + 5000 - 19000, $h30['saldo_final']);
        $this->assertSame('Descubierto', $h30['semaforo']);
        $this->assertEquals(16000 + 2000 + 2000, $p['horizontes']['60']['salidas']);    // a los 60 días entra la segunda cuota
        $this->assertSame(1, $p['excluidas']['cobros_vencidos']);
        $this->assertNotEmpty($p['supuestos']);
    }

    public function test_el_grupo_excluye_vinculadas_y_una_empresa_las_incluye(): void
    {
        $e1 = $this->empresa();
        $e2 = $this->empresa('20100000025');
        $this->cp($e1, 'Cobrar', 1000, $this->dia(5), false, 'A');
        $this->cp($e1, 'Cobrar', 400, $this->dia(5), true, 'B');
        $g = $this->como('gerencia');
        $d = $g->getJson('/api/tesoreria/resumen')->json('tarjetas.por_cobrar');
        $this->assertEquals(1000, $d['monto']);
        $this->assertEquals(400, $d['vinculadas_excluidas']);
        $this->assertEquals(1400, $g->getJson('/api/tesoreria/resumen?empresa_id='.$e1->id)->json('tarjetas.por_cobrar.monto'));
        $this->assertEquals(0, $g->getJson('/api/tesoreria/resumen?empresa_id='.$e2->id)->json('tarjetas.por_cobrar.monto'));
    }

    public function test_graficos_excluyen_transferencias_internas(): void
    {
        $e = $this->empresa();
        foreach ([['Entrada', 'Ventas', 1000], ['Salida', 'Proveedores', 300], ['Salida', 'Planilla', 200], ['Salida', 'Transferencias internas', 5000]] as [$es, $cat, $imp]) {
            Flujo::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-11', 'entrada_salida' => $es, 'categoria' => $cat, 'importe' => $imp]);
        }
        $g = $this->como('gerencia')->getJson('/api/tesoreria/resumen')->json('graficos');
        $this->assertSame('2026-11', $g['periodo']);
        $this->assertSame(['Proveedores', 'Planilla'], array_column($g['egresos_por_categoria'], 'categoria'));
        $this->assertEquals(500, $g['saldo_mensual'][0]['neto']);
    }

    public function test_cada_bloque_respeta_los_permisos_y_el_alcance(): void
    {
        $e1 = $this->empresa();
        $e2 = $this->empresa('20100000025');
        $this->cp($e1, 'Cobrar', 100, $this->dia(3));
        $this->cp($e2, 'Cobrar', 900, $this->dia(3));
        $u = User::factory()->create(['role' => 'tesoreria']);
        $u->empresasAsignadas()->attach($e1->id);
        $t = $this->actingAs($u, 'api');
        $this->assertEquals(100, $t->getJson('/api/tesoreria/resumen')->json('tarjetas.por_cobrar.monto'));
        $t->getJson('/api/tesoreria/resumen?empresa_id='.$e2->id)->assertForbidden();
        $this->como('rrhh')->getJson('/api/tesoreria/resumen')->assertForbidden();
        // Un perfil que solo ve cobros y pagos no recibe liquidez ni flujos.
        $r = $this->como('gerencia')->postJson('/api/roles', ['nombre' => 'Solo cobros', 'permisos' => ['cobros-pagos' => ['ver']]])->json();
        $d = $this->como($r['clave'])->getJson('/api/tesoreria/resumen')->assertOk()->json();
        $this->assertNull($d['tarjetas']['liquidez']);
        $this->assertNull($d['tarjetas']['deuda']);
        $this->assertNull($d['proyeccion']);
        $this->assertNull($d['graficos']);
        $this->assertNotNull($d['tarjetas']['por_cobrar']);
    }

    public function test_alertas_por_egreso_repetido_y_pagos_sin_sustento(): void
    {
        $e = $this->empresa();
        $c = Cuenta::forceCreate(['empresa_id' => $e->id, 'nombre' => 'BCP', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco', 'activa' => true]);
        foreach ([1, 2] as $_) {
            Flujo::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-11', 'entrada_salida' => 'Salida', 'categoria' => 'Servicios', 'detalle' => 'Alquiler oficina', 'importe' => 3000]);
        }
        MovimientoBancario::forceCreate(['empresa_id' => $e->id, 'cuenta_id' => $c->id, 'fecha' => $this->dia(-1), 'concepto' => 'PAGO', 'importe' => -800]);

        $alertas = collect($this->como('gerencia')->getJson('/api/tesoreria/resumen')->assertOk()->json('alertas'));

        $this->assertStringContainsString('Alquiler oficina', $alertas->firstWhere('tipo', 'Posible pago duplicado')['detalle']);
        $this->assertStringContainsString('1 pago(s)', $alertas->firstWhere('tipo', 'Pagos observados')['detalle']);
    }

    public function test_alerta_de_caja_minima_cuando_el_flujo_cruza_el_piso(): void
    {
        $e = $this->empresa();
        $this->saldo($e, 10000);
        $this->cp($e, 'Pagar', 8000, $this->dia(5));
        $this->como('gerencia');

        $sinPiso = collect($this->getJson('/api/tesoreria/resumen')->json('alertas'))->pluck('tipo');
        $this->assertNotContains('Caja mínima', $sinPiso);

        $this->putJson('/api/pagos-observados/ajustes', ['umbral_alta' => 10000, 'umbral_media' => 3000, 'categorias_genericas' => ['Otros egresos'], 'caja_minima' => 5000])->assertOk();
        $d = $this->getJson('/api/tesoreria/resumen')->json();
        $this->assertTrue($d['tarjetas']['caja_minima']['cruza']);
        $this->assertSame($this->dia(5), $d['tarjetas']['caja_minima']['fecha_cruce']);
        $this->assertContains('Caja mínima', array_column($d['alertas'], 'tipo'));

        $this->putJson('/api/pagos-observados/ajustes', ['umbral_alta' => 10000, 'umbral_media' => 3000, 'categorias_genericas' => ['Otros egresos'], 'caja_minima' => 1000])->assertOk();
        $this->assertFalse($this->getJson('/api/tesoreria/resumen')->json('tarjetas.caja_minima.cruza'));
    }

    public function test_calendario_reune_vencimientos_del_mes_por_dia(): void
    {
        $e = $this->empresa();
        $this->cp($e, 'Cobrar', 1000, now()->toDateString(), false, 'F1', 'Cliente');
        $this->cp($e, 'Pagar', 400, now()->toDateString(), false, 'F2', 'Proveedor');
        $this->cp($e, 'Pagar', 999, now()->addMonths(2)->toDateString(), false, 'F3', 'Otro mes');
        Deuda::forceCreate(['empresa_id' => $e->id, 'acreedor' => 'Banco', 'capital_pendiente' => 5000, 'cuota' => 250, 'proximo_vencimiento' => now()->toDateString(), 'cuotas_pendientes' => 1]);

        $d = $this->como('gerencia')->getJson('/api/tesoreria/calendario?periodo='.now()->format('Y-m'))->assertOk()->json();

        $this->assertEquals(1000, $d['totales']['cobros']);
        $this->assertEquals(400, $d['totales']['pagos']);
        $this->assertEquals(250, $d['totales']['cuotas']);
        $this->assertCount(1, $d['dias']);
        $this->assertCount(3, $d['dias'][0]['eventos']);
        $this->como('rrhh')->getJson('/api/tesoreria/calendario')->assertOk();
    }

    public function test_liquidez_sale_de_bancos_y_caja_y_no_suma_cuentas_incompletas(): void
    {
        $e = $this->empresa();
        $this->saldo($e, 8000);
        Banco::forceCreate(['empresa_id' => $e->id, 'fecha_corte' => $this->dia(0), 'banco' => 'BBVA', 'saldo_extracto' => 5000]);   // sin fondos restringidos: no hay disponible
        $c = Cuenta::forceCreate(['empresa_id' => $e->id, 'nombre' => 'Caja', 'moneda' => 'PEN', 'tipo_saldo' => 'Banco', 'activa' => true]);
        SaldoDiario::forceCreate(['empresa_id' => $e->id, 'cuenta_id' => $c->id, 'fecha' => $this->dia(0), 'saldo_cierre' => 999999]);   // el cierre diario no es la fuente

        $l = $this->como('gerencia')->getJson('/api/tesoreria/resumen')->assertOk()->json('tarjetas.liquidez');

        $this->assertEquals(8000, $l['total_soles']);
        $this->assertSame(1, $l['sin_saldo']);
        $this->assertEquals(999999, $l['cierre_diario']['total_soles']);
    }
}

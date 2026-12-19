<?php

namespace Tests\Feature;

use App\Models\CuotaDeuda;
use App\Models\Deuda;
use App\Models\Empresa;
use App\Models\User;
use App\Tesoreria\CronogramaDeuda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** Cronograma de cuotas de un préstamo: se genera, se paga cuota por cuota y el préstamo se actualiza solo. */
class CronogramaDeudaTest extends TestCase
{
    use RefreshDatabase;

    private function deuda(): Deuda
    {
        $e = Empresa::first() ?? Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'Empresa A']);

        return Deuda::create(['empresa_id' => $e->id, 'acreedor' => 'BBVA', 'moneda' => 'PEN', 'capital_pendiente' => 10000, 'monto_original' => 10000]);
    }

    private function generar(Deuda $d, array $extra = []): TestResponse
    {
        return $this->postJson("/api/deudas/{$d->id}/cronograma", $extra + ['capital' => 12000, 'cuotas' => 12, 'primera_fecha' => now()->addDays(10)->toDateString(), 'tasa' => 18]);
    }

    public function test_el_calculo_cierra_en_cero_y_la_cuota_es_fija(): void
    {
        $f = (new CronogramaDeuda)->generar(12000, 12, '2027-02-15', 18);
        $this->assertCount(12, $f);
        $this->assertEqualsWithDelta(12000, array_sum(array_column($f, 'capital')), 0.001);
        $c1 = $f[0]['capital'] + $f[0]['interes'];
        $this->assertEqualsWithDelta($c1, $f[5]['capital'] + $f[5]['interes'], 0.02);
        $this->assertGreaterThan($f[11]['interes'], $f[0]['interes']);
        $this->assertSame('2027-03-15', $f[1]['fecha_vencimiento']);

        $sin = (new CronogramaDeuda)->generar(1200, 4, '2027-01-31', null);
        $this->assertSame([300.0, 300.0, 300.0, 300.0], array_column($sin, 'capital'));
        $this->assertSame('2027-02-28', $sin[1]['fecha_vencimiento']);
    }

    public function test_generar_actualiza_el_prestamo(): void
    {
        $d = $this->deuda();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->generar($d)->assertCreated()->assertJsonPath('resumen.cuotas', 12)->assertJsonPath('deuda.cuotas_pendientes', 12);
        $d->refresh();
        $this->assertEquals(12000, $d->capital_pendiente);
        $this->assertSame('Al día', $d->estado_deuda);
        $this->assertNotNull($d->proximo_vencimiento);
        $this->assertGreaterThan(0, (float) $d->cuota);
    }

    public function test_pagar_baja_el_capital_y_el_historial_queda_en_la_bitacora(): void
    {
        $d = $this->deuda();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->generar($d, ['con_interes' => false]);
        $c1 = CuotaDeuda::where('numero', 1)->first();

        $this->postJson("/api/cuotas-deuda/{$c1->id}/pagar", ['fecha_pago' => now()->toDateString(), 'referencia' => 'OP-1'])
            ->assertOk()->assertJsonPath('cuotas.0.pagado_por_nombre', fn ($n) => is_string($n))->assertJsonPath('resumen.pagadas', 1)->assertJsonPath('deuda.cuotas_pendientes', 11);
        $this->assertEquals(11000, $d->fresh()->capital_pendiente);
        $this->assertDatabaseHas('auditoria', ['accion' => 'cuota_pagada', 'recurso' => 'deudas', 'registro_id' => $d->id]);
        $this->postJson("/api/cuotas-deuda/{$c1->id}/pagar", ['fecha_pago' => now()->toDateString()])->assertUnprocessable();   // ya pagada
        $this->generar($d)->assertUnprocessable();                                                                              // hay pagos: no se regenera
    }

    public function test_pago_parcial_se_acumula_y_no_excede_la_cuota(): void
    {
        $d = $this->deuda();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->generar($d, ['con_interes' => false, 'capital' => 1200, 'cuotas' => 12]);          // cuotas de 100
        $c = CuotaDeuda::where('numero', 1)->first();
        $hoy = now()->toDateString();

        $this->postJson("/api/cuotas-deuda/{$c->id}/pagar", ['fecha_pago' => $hoy, 'monto' => 40])->assertOk();
        $this->assertSame('Parcial', $c->fresh()->estado);
        $this->postJson("/api/cuotas-deuda/{$c->id}/pagar", ['fecha_pago' => $hoy, 'monto' => 70])->assertUnprocessable();      // excede lo que falta
        $this->postJson("/api/cuotas-deuda/{$c->id}/pagar", ['fecha_pago' => $hoy, 'monto' => 60])->assertOk();
        $this->assertSame('Pagada', $c->fresh()->estado);
        $this->assertEquals(100, $c->fresh()->monto_pagado);
        $this->postJson("/api/cuotas-deuda/{$c->id}/pagar", ['fecha_pago' => now()->addDay()->toDateString(), 'monto' => 1])->assertUnprocessable();
    }

    public function test_pagar_todo_cancela_y_revertir_lo_reabre(): void
    {
        $d = $this->deuda();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->generar($d, ['con_interes' => false, 'capital' => 200, 'cuotas' => 2]);
        $hoy = now()->toDateString();
        foreach (CuotaDeuda::orderBy('numero')->get() as $c) {
            $this->postJson("/api/cuotas-deuda/{$c->id}/pagar", ['fecha_pago' => $hoy])->assertOk();
        }
        $this->assertSame('Cancelado', $d->fresh()->estado_deuda);

        $c2 = CuotaDeuda::where('numero', 2)->first();
        $this->postJson("/api/cuotas-deuda/{$c2->id}/revertir", ['motivo' => 'corto'])->assertUnprocessable();
        $this->postJson("/api/cuotas-deuda/{$c2->id}/revertir", ['motivo' => 'Se registró por error el pago'])->assertOk();
        $d->refresh();
        $this->assertSame('Al día', $d->estado_deuda);
        $this->assertEquals(100, $d->capital_pendiente);
        $this->assertSame(1, $d->cuotas_pendientes);
    }

    public function test_una_cuota_vencida_marca_el_prestamo_como_atrasado(): void
    {
        $d = $this->deuda();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->generar($d, ['primera_fecha' => now()->subDays(40)->toDateString(), 'cuotas' => 3, 'capital' => 300, 'con_interes' => false])->assertCreated();
        $this->assertSame('Atrasado', $d->fresh()->estado_deuda);
        $this->getJson("/api/deudas/{$d->id}/cronograma")->assertOk()->assertJsonPath('resumen.vencidas', 2);
    }

    public function test_el_calendario_usa_las_cuotas_reales(): void
    {
        $d = $this->deuda();
        $g = User::factory()->create(['role' => 'gerencia']);
        $this->actingAs($g, 'api');
        $f = now()->addDays(3);
        $this->generar($d, ['primera_fecha' => $f->toDateString(), 'cuotas' => 2, 'capital' => 1000, 'con_interes' => false, 'otros' => 10])->assertCreated();
        $r = $this->getJson('/api/tesoreria/calendario?periodo='.$f->format('Y-m'))->assertOk();
        $cuotas = collect($r->json('dias'))->flatMap(fn ($x) => $x['eventos'])->where('tipo', 'Cuota');
        $this->assertTrue($cuotas->contains(fn ($e) => $e['importe'] == 510 && str_contains($e['detalle'], 'cuota 1')));
    }

    public function test_sin_permiso_o_con_el_prestamo_bloqueado_no_se_cambia(): void
    {
        $d = $this->deuda();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->generar($d)->assertCreated();
        $d->forceFill(['estado' => 'Validado'])->save();
        $this->generar($d)->assertUnprocessable();
        $c = CuotaDeuda::first();
        $this->postJson("/api/cuotas-deuda/{$c->id}/pagar", ['fecha_pago' => now()->toDateString()])->assertUnprocessable();
        $this->getJson("/api/deudas/{$d->id}/cronograma")->assertOk()->assertJsonPath('bloqueado', true);
    }

    /** @param list<list<mixed>> $filas */
    private function excel(array $filas): UploadedFile
    {
        $libro = new Spreadsheet;
        $libro->getActiveSheet()->fromArray($filas);
        $ruta = tempnam(sys_get_temp_dir(), 'crono').'.xlsx';
        (new Xlsx($libro))->save($ruta);

        return new UploadedFile($ruta, 'cronograma.xlsx', null, null, true);
    }

    public function test_importa_el_cronograma_del_banco_primero_revisa_y_luego_guarda(): void
    {
        $d = $this->deuda();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $archivo = $this->excel([
            ['BBVA - Cronograma de pagos'], [],
            ['N° Cuota', 'Fecha de Vencimiento', 'Amortización', 'Intereses', 'Seguro desgravamen', 'Cuota'],
            [1, '15/02/2027', 'S/ 800.00', 150, 5, 955],
            [2, '15/03/2027', 800, 120.5, 5, 925.5],
            [3, '15/04/2027', 800, 90, 5, 895],
            [], ['Total', '', 2400, 360.5, 15, 2775.5],
        ]);

        $vista = $this->postJson("/api/deudas/{$d->id}/cronograma/importar", ['archivo' => $archivo])->assertOk();
        $vista->assertJsonPath('guardado', false)->assertJsonCount(3, 'filas')->assertJsonPath('total_capital', 2400)->assertJsonPath('filas.1.fecha_vencimiento', '2027-03-15');
        $this->assertSame(0, CuotaDeuda::count());                                                  // revisar no guarda

        $this->postJson("/api/deudas/{$d->id}/cronograma/importar", ['archivo' => $this->excel([
            ['N° Cuota', 'Fecha de Vencimiento', 'Amortización', 'Intereses', 'Seguro desgravamen', 'Cuota'], [1, '15/02/2027', 800, 150, 5, 955], [2, '15/03/2027', 800, 120.5, 5, 925.5], [3, '15/04/2027', 800, 90, 5, 895]]), 'confirmar' => 1])
            ->assertOk()->assertJsonPath('guardado', true);
        $this->assertSame(3, CuotaDeuda::count());
        $this->assertEquals(2400, $d->fresh()->capital_pendiente);
        $this->assertEquals('955.00', CuotaDeuda::where('numero', 1)->first()->total);
        $this->assertDatabaseHas('auditoria', ['accion' => 'cronograma_importado']);
    }

    public function test_importa_con_cuota_total_sin_columna_de_capital_y_avisa_si_no_cuadra(): void
    {
        $d = $this->deuda();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $r = $this->postJson("/api/deudas/{$d->id}/cronograma/importar", ['archivo' => $this->excel([['Fecha', 'Cuota', 'Interés'], ['2027-02-10', 500, 100], ['2027-03-10', 500, 80]])])->assertOk();
        $r->assertJsonPath('filas.0.capital', 400)->assertJsonPath('filas.1.capital', 420);
        $this->assertStringContainsString('no coincide', implode(' ', $r->json('avisos')));
    }

    public function test_importar_con_errores_no_guarda_y_los_senala_por_fila(): void
    {
        $d = $this->deuda();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $r = $this->postJson("/api/deudas/{$d->id}/cronograma/importar", ['confirmar' => 1, 'archivo' => $this->excel([['Fecha', 'Capital', 'Interés'], ['15/02/2027', 100, 5], ['pronto', 100, 5]])])->assertOk();
        $r->assertJsonPath('guardado', false)->assertJsonPath('errores.0.fila', 3);
        $this->assertSame(0, CuotaDeuda::count());
        $this->postJson("/api/deudas/{$d->id}/cronograma/importar", ['archivo' => $this->excel([['Nada', 'util'], [1, 2]])])->assertOk()->assertJsonPath('guardado', false)->assertJsonCount(1, 'errores');
    }

    public function test_no_se_reemplaza_un_cronograma_con_pagos_y_se_corrige_una_cuota(): void
    {
        $d = $this->deuda();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $this->generar($d, ['con_interes' => false, 'capital' => 300, 'cuotas' => 3])->assertCreated();
        [$c1, $c2] = CuotaDeuda::orderBy('numero')->take(2)->get();

        $this->putJson("/api/cuotas-deuda/{$c2->id}", ['interes' => 12.5, 'otros' => 3])->assertOk();
        $this->assertEquals('115.50', $c2->fresh()->total);
        $this->postJson("/api/cuotas-deuda/{$c1->id}/pagar", ['fecha_pago' => now()->toDateString()])->assertOk();
        $this->putJson("/api/cuotas-deuda/{$c1->id}", ['interes' => 1])->assertUnprocessable();    // con pagos no se corrige
        $this->postJson("/api/deudas/{$d->id}/cronograma/importar", ['archivo' => $this->excel([['Fecha', 'Capital'], ['2027-02-10', 300]])])->assertUnprocessable();
    }

    public function test_importa_un_csv_con_punto_y_coma_y_tildes(): void
    {
        $d = $this->deuda();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api');
        $ruta = tempnam(sys_get_temp_dir(), 'crono');
        file_put_contents($ruta, "Cronograma BANCO X\nN° Cuota;Fecha de Vencimiento;Amortización;Intereses;Seguro\n1;15/03/2027;300,50;20,25;2\n2;15/04/2027;300;10;2\n");
        $r = $this->postJson("/api/deudas/{$d->id}/cronograma/importar", ['archivo' => new UploadedFile($ruta, 'c.csv', 'text/csv', null, true)])->assertOk();
        $r->assertJsonCount(2, 'filas')->assertJsonPath('filas.0.capital', 300.5)->assertJsonPath('filas.0.interes', 20.25)->assertJsonPath('filas.0.otros', 2);
    }
}

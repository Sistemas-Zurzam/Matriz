<?php

namespace Tests\Feature;

use App\Models\Banco;
use App\Models\CobroPago;
use App\Models\Dotacion;
use App\Models\Empresa;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ImportacionTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol]), 'api');
    }

    /** Arma un .xlsx con la misma disposición que la plantilla: encabezados en la fila 7, datos desde la 8. */
    private function excel(array $hojas): UploadedFile
    {
        $x = new Spreadsheet;
        $x->removeSheetByIndex(0);
        foreach ($hojas as $nombre => [$encabezadoB, $filas]) {
            $h = $x->createSheet();
            $h->setTitle($nombre);
            $h->setCellValue('B7', $encabezadoB);
            foreach ($filas as $i => $fila) {
                foreach ($fila as $col => $valor) {
                    $h->setCellValue($col.(8 + $i), $valor);
                }
            }
        }
        $ruta = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        IOFactory::createWriter($x, 'Xlsx')->save($ruta);

        return new UploadedFile($ruta, 'plantilla.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function libroValido(): UploadedFile
    {
        return $this->excel([
            'Empresas' => ['RUC (11 dígitos)', [['B' => '20100000017', 'C' => 'LIVEX SAC', 'M' => 'ambos', 'H' => '1,500.50']]],
            'T_Bancos' => ['RUC empresa', [
                ['B' => '20100000017', 'D' => '16/12/2026', 'E' => 'BCP', 'F' => 1234, 'G' => 'pen', 'I' => 1000, 'J' => 900, 'K' => 100],
            ]],
            'T_Cobros_Pagos' => ['RUC empresa', [
                ['B' => '20100000017', 'D' => 'cobrar', 'E' => 'Cliente X', 'G' => 'Sí', 'H' => 'F001-1', 'L' => 500],
            ]],
        ]);
    }

    public function test_importa_la_plantilla_y_normaliza_valores(): void
    {
        $r = $this->como('gerencia')->post('/api/importaciones', ['archivo' => $this->libroValido()], ['Accept' => 'application/json']);
        $r->assertOk()->assertJsonPath('ok', true)->assertJsonPath('total_creadas', 3);
        $e = Empresa::first();
        $this->assertEquals(1500.5, $e->capital_social);
        $this->assertSame('Ambos', $e->clientes);
        $b = Banco::first();
        $this->assertSame('1234', $b->ultimos4);
        $this->assertSame('2026-12-16', substr((string) $b->fecha_corte, 0, 10));
        $this->assertSame('900.00', $b->disponible);
        $this->assertTrue((bool) CobroPago::first()->vinculada);
    }

    public function test_simulacion_no_guarda_nada(): void
    {
        $this->como('gerencia')->post('/api/importaciones', ['archivo' => $this->libroValido(), 'simular' => 1], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('total_creadas', 3)->assertJsonPath('simulacion', true);
        $this->assertSame(0, Empresa::count());
    }

    public function test_un_error_cancela_todo_y_informa_la_fila(): void
    {
        $x = $this->excel([
            'Empresas' => ['RUC', [['B' => '20100000017', 'C' => 'LIVEX SAC']]],
            'T_Bancos' => ['RUC', [
                ['B' => '20100000017', 'D' => '16/12/2026', 'E' => 'BCP'],
                ['B' => '20999999999', 'D' => '16/12/2026', 'E' => 'BBVA'],      // RUC no registrado
                ['B' => '20100000017', 'D' => '31/02/2026', 'E' => 'IBK'],       // fecha imposible
            ]],
        ]);
        $r = $this->como('gerencia')->post('/api/importaciones', ['archivo' => $x], ['Accept' => 'application/json']);
        $r->assertOk()->assertJsonPath('ok', false)->assertJsonPath('total_errores', 2);
        $this->assertSame([9, 10], collect($r->json('hojas.1.errores'))->pluck('fila')->all());
        $this->assertCount(1, $r->json('hojas.1.errores.0.mensajes'), 'un solo mensaje por problema, sin repetir');
        $this->assertSame(0, Empresa::count(), 'no debe quedar nada a medias');
        $this->assertSame(0, Banco::count());
    }

    public function test_rechaza_duplicados_en_sistema_y_en_el_archivo(): void
    {
        $fila = ['B' => '20100000017', 'C' => 'LIVEX SAC'];
        $this->como('gerencia')->post('/api/importaciones', ['archivo' => $this->excel(['Empresas' => ['RUC', [$fila, $fila]]])], ['Accept' => 'application/json'])
            ->assertJsonPath('total_errores', 1);
        $this->como('gerencia')->post('/api/importaciones', ['archivo' => $this->excel(['Empresas' => ['RUC', [$fila]]])], ['Accept' => 'application/json'])->assertJsonPath('ok', true);
        $this->como('gerencia')->post('/api/importaciones', ['archivo' => $this->excel(['Empresas' => ['RUC', [$fila]]])], ['Accept' => 'application/json'])
            ->assertJsonPath('ok', false);
        $this->assertSame(1, Empresa::count());
    }

    public function test_hoja_con_otro_formato_se_rechaza(): void
    {
        $x = $this->excel(['T_Bancos' => ['Cualquier cosa', [['B' => '20100000017']]]]);
        $this->como('gerencia')->post('/api/importaciones', ['archivo' => $x], ['Accept' => 'application/json'])
            ->assertJsonPath('ok', false);
    }

    public function test_tesoreria_no_carga_empresas_ni_planilla(): void
    {
        Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
        $x = $this->excel([
            'Empresas' => ['RUC', [['B' => '20100000025', 'C' => 'OTRA SAC']]],
            'RH_Dotacion' => ['RUC', [['B' => '20100000017', 'D' => '2026-11', 'F' => 'Ventas', 'H' => 'Planilla', 'I' => 3]]],
            'T_Bancos' => ['RUC', [['B' => '20100000017', 'D' => '16/12/2026', 'E' => 'BCP']]],
        ]);
        $r = $this->como('tesoreria')->post('/api/importaciones', ['archivo' => $x], ['Accept' => 'application/json']);
        $r->assertJsonPath('ok', true)->assertJsonPath('total_creadas', 1);
        $this->assertSame(1, Empresa::count());
        $this->assertSame(0, Dotacion::count());
        $this->assertCount(2, array_filter($r->json('hojas'), fn ($h) => isset($h['omitida'])));
    }

    public function test_revertir_lote_y_bloqueo_si_hay_validados(): void
    {
        $g = $this->como('gerencia');
        $id = $g->post('/api/importaciones', ['archivo' => $this->libroValido()], ['Accept' => 'application/json'])->json('importacion_id');
        $this->assertNotNull($id);
        Banco::first()->forceFill(['estado' => 'Validado'])->save();
        $g->postJson("/api/importaciones/$id/revertir")->assertStatus(409);
        $this->assertSame(1, Banco::count());

        Banco::first()->forceFill(['estado' => 'Registrado'])->save();
        $g->postJson("/api/importaciones/$id/revertir")->assertOk();
        $this->assertSame(0, Empresa::count());
        $g->postJson("/api/importaciones/$id/revertir")->assertStatus(409);
    }

    public function test_esquema_depende_del_rol(): void
    {
        $r = $this->como('rrhh')->getJson('/api/esquema')->assertOk();
        $this->assertSame(['empresas', 'personas', 'socios', 'marcas', 'catalogos', 'dotacion', 'rh-indicadores', 'rh-obligaciones'], array_keys($r->json()));
        $this->assertNotContains('crear', $r->json('empresas.acciones'));
        $this->assertContains('crear', $r->json('dotacion.acciones'));
        $tipo = collect($r->json('dotacion.campos'))->keyBy('clave');
        $this->assertSame('select', $tipo['modalidad']['tipo']);
        $this->assertContains('Honorarios', $tipo['modalidad']['opciones']);
        $this->assertSame('empresa', $tipo['empresa_id']['tipo']);
        $this->assertSame('periodo', $tipo['periodo']['tipo']);
    }

    public function test_importa_la_hoja_socios(): void
    {
        $x = $this->excel([
            'Empresas' => ['RUC', [['B' => '20100000017', 'C' => 'LIVEX SAC']]],
            'Socios' => ['RUC', [
                ['B' => '20100000017', 'D' => 'Socio A', 'E' => 'natural', 'F' => 70, 'J' => '01/01/2025', 'K' => 35000],
                ['B' => '20100000017', 'D' => 'Socio B', 'E' => 'Jurídica', 'F' => '30'],
            ]],
        ]);
        $this->como('gerencia')->post('/api/importaciones', ['archivo' => $x], ['Accept' => 'application/json'])->assertJsonPath('total_creadas', 3);
        $this->assertSame(2, Socio::count());
        $this->assertSame('Natural', Socio::first()->tipo_persona);
    }

    public function test_empresas_carga_los_campos_de_la_ficha_completa_y_los_socios(): void
    {
        $libro = $this->excel([
            'Empresas' => ['RUC (11 dígitos)', [[
                'B' => '20100000017', 'C' => 'LIVEX SAC', 'Q' => 'habido', 'R' => 'Ana Pérez', 'S' => 'Lima; Arequipa', 'T' => 'Ventas', 'U' => 'Producción',
                'V' => '3,800.00', 'W' => 6500, 'X' => 'Licencia vigente', 'Y' => 'CM-001', 'Z' => 'operativa', 'AA' => '20/11/2026',
            ]]],
            'Socios' => ['RUC empresa', [['B' => '20100000017', 'D' => 'Socio A', 'F' => 100]]],
        ]);
        $this->como('gerencia')->post('/api/importaciones', ['archivo' => $libro], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('ok', true);

        $e = Empresa::where('ruc', '20100000017')->first();
        $this->assertSame('Habido', $e->condicion_tributaria);
        $this->assertSame('Ana Pérez', $e->gerente);
        $this->assertSame('Operativa', $e->estado_operativo);
        $this->assertEquals(3800, $e->costo_tributario_mensual);
        $this->assertSame('2026-11-20', substr((string) $e->fecha_ultima_revision, 0, 10));
        $this->assertSame(1, Socio::where('empresa_id', $e->id)->count());
    }

    public function test_la_plantilla_de_empresas_se_descarga_y_se_puede_importar(): void
    {
        $this->como('gerencia');
        $res = $this->get('/api/importaciones/plantilla-empresas')->assertOk();
        $ruta = tempnam(sys_get_temp_dir(), 'pl').'.xlsx';
        file_put_contents($ruta, $res->streamedContent());

        $libro = IOFactory::load($ruta);
        $hoja = $libro->getSheetByName('Empresas');
        $this->assertStringStartsWith('RUC', (string) $hoja->getCell('B7')->getValue());
        $hoja->setCellValueExplicit('B8', '20100000777', DataType::TYPE_STRING);
        $hoja->setCellValue('C8', 'EMPRESA NUEVA SAC');
        $hoja->setCellValue('F8', 'Activo');
        $hoja->setCellValue('M8', 'Ambos');
        IOFactory::createWriter($libro, 'Xlsx')->save($ruta);

        $archivo = new UploadedFile($ruta, 'plantilla_empresas.xlsx', null, null, true);
        $this->post('/api/importaciones', ['archivo' => $archivo], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('total_creadas', 1);
        $this->assertDatabaseHas('empresas', ['ruc' => '20100000777', 'razon_social' => 'EMPRESA NUEVA SAC']);
    }

    public function test_la_plantilla_de_empresas_exige_permiso_de_crear(): void
    {
        $this->como('tesoreria')->get('/api/importaciones/plantilla-empresas')->assertForbidden();
    }
}

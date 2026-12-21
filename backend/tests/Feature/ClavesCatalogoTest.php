<?php

namespace Tests\Feature;

use App\Models\Dotacion;
use App\Models\Empresa;
use App\Models\Flujo;
use App\Models\ItemCatalogo;
use App\Models\Marca;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/** Área, marca y centro de costo se guardan como claves de sus catálogos, no como texto libre. */
class ClavesCatalogoTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol]), 'api');
    }

    private function empresa(string $ruc = '20100000017'): Empresa
    {
        return Empresa::forceCreate(['ruc' => $ruc, 'razon_social' => 'LIVEX '.$ruc]);
    }

    private function marca(Empresa $e, string $nombre = 'Overshark'): Marca
    {
        return Marca::forceCreate(['nombre' => $nombre, 'empresa_id' => $e->id]);
    }

    public function test_el_flujo_guarda_la_marca_y_el_centro_de_costo_como_clave_y_devuelve_su_nombre(): void
    {
        $e = $this->empresa();
        $m = $this->marca($e);
        $cc = ItemCatalogo::forceCreate(['tipo' => 'centro_costo', 'nombre' => 'Ventas']);
        $base = ['empresa_id' => $e->id, 'periodo' => '2026-11', 'entrada_salida' => 'Entrada', 'categoria' => 'Ventas', 'importe' => 100];

        $r = $this->como('tesoreria')->postJson('/api/flujos', $base + ['marca_id' => $m->id, 'centro_costo_id' => $cc->id])->assertCreated();
        $r->assertJsonPath('marca', 'Overshark')->assertJsonPath('centro_costo', 'Ventas');
        $this->assertDatabaseHas('flujos', ['marca_id' => $m->id, 'centro_costo_id' => $cc->id]);

        // Una marca inexistente, o un departamento donde va un centro de costo, se rechazan.
        $dep = ItemCatalogo::forceCreate(['tipo' => 'departamento', 'nombre' => 'Comercial']);
        $this->como('tesoreria')->postJson('/api/flujos', $base + ['marca_id' => 9999])->assertStatus(422)->assertJsonValidationErrors('marca_id');
        $this->como('tesoreria')->postJson('/api/flujos', $base + ['centro_costo_id' => $dep->id])->assertStatus(422)->assertJsonValidationErrors('centro_costo_id');

        // La marca debe ser de la misma razón social que el registro.
        $otra = $this->empresa('20100000009');
        $this->como('tesoreria')->postJson('/api/flujos', ['empresa_id' => $otra->id] + $base + ['marca_id' => $m->id])->assertStatus(422)->assertJsonValidationErrors('marca_id');

        $this->como('tesoreria')->getJson('/api/flujos?buscar=overshark')->assertJsonCount(1, 'data');
        $this->como('tesoreria')->getJson('/api/flujos?buscar=ventas')->assertJsonCount(1, 'data');
    }

    public function test_el_excel_exportado_trae_los_nombres_y_no_las_claves(): void
    {
        $e = $this->empresa();
        $dep = ItemCatalogo::forceCreate(['tipo' => 'departamento', 'nombre' => 'Operaciones']);
        Dotacion::forceCreate(['empresa_id' => $e->id, 'periodo' => '2026-11', 'area_id' => $dep->id, 'marca_id' => $this->marca($e)->id, 'modalidad' => 'Planilla', 'personas' => 2]);

        $r = $this->como('rrhh')->get('/api/dotacion/exportar');
        $ruta = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($ruta, $r->streamedContent());
        $h = IOFactory::load($ruta)->getActiveSheet();
        $fila = array_map(fn ($c) => $h->getCell($c.'2')->getValue(), range('A', 'F'));
        $this->assertContains('Operaciones', $fila);
        $this->assertContains('Overshark', $fila);
    }

    public function test_dotacion_exige_un_area_del_catalogo_de_departamentos(): void
    {
        $e = $this->empresa();
        $dep = ItemCatalogo::forceCreate(['tipo' => 'departamento', 'nombre' => 'Operaciones']);
        $cc = ItemCatalogo::forceCreate(['tipo' => 'centro_costo', 'nombre' => 'Ventas']);
        $base = ['empresa_id' => $e->id, 'periodo' => '2026-11', 'modalidad' => 'Planilla', 'personas' => 3];

        $this->como('rrhh')->postJson('/api/dotacion', $base)->assertStatus(422)->assertJsonValidationErrors('area_id');
        $this->como('rrhh')->postJson('/api/dotacion', $base + ['area_id' => $cc->id])->assertStatus(422)->assertJsonValidationErrors('area_id');
        $this->como('rrhh')->postJson('/api/dotacion', $base + ['area_id' => $dep->id])->assertCreated()->assertJsonPath('area', 'Operaciones');
        $this->como('rrhh')->getJson('/api/dotacion?buscar=operaciones')->assertJsonCount(1, 'data');
    }

    public function test_el_esquema_describe_estos_campos_como_listas_y_no_como_texto(): void
    {
        $campos = collect($this->como('gerencia')->getJson('/api/esquema')->json('dotacion.campos'))->keyBy('clave');
        $this->assertSame('departamento', $campos['area_id']['tipo']);
        $this->assertSame('marca', $campos['marca_id']['tipo']);
        $f = collect($this->como('gerencia')->getJson('/api/esquema')->json('flujos.campos'))->keyBy('clave');
        $this->assertSame('centro_costo', $f['centro_costo_id']['tipo']);
        $this->assertArrayNotHasKey('marca', $f->all());
    }

    public function test_no_se_puede_quitar_una_marca_que_ya_se_usa(): void
    {
        $g = $this->como('gerencia');
        $id = $g->postJson('/api/empresas', ['ruc' => '20100000041', 'razon_social' => 'UNO SAC', 'marcas' => 'Overshark, Box Prime'])->json('id');
        $m = Marca::where('nombre', 'Overshark')->first();
        Flujo::forceCreate(['empresa_id' => $id, 'periodo' => '2026-11', 'entrada_salida' => 'Entrada', 'categoria' => 'Ventas', 'importe' => 10, 'marca_id' => $m->id]);

        $g->putJson("/api/empresas/{$id}", ['marcas' => 'Box Prime'])->assertStatus(422)->assertJsonValidationErrors('marcas');
        $this->assertDatabaseHas('marcas', ['nombre' => 'Overshark']);
        $g->putJson("/api/empresas/{$id}", ['marcas' => 'Overshark'])->assertOk();   // las que no se usan sí se quitan
        $this->assertDatabaseMissing('marcas', ['nombre' => 'Box Prime']);
    }

    private function excel(array $hojas): UploadedFile
    {
        $x = new Spreadsheet();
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

    public function test_el_importador_enlaza_por_nombre_crea_areas_nuevas_y_exige_que_la_marca_exista(): void
    {
        $e = $this->empresa();
        $this->marca($e, 'Overshark');
        ItemCatalogo::forceCreate(['tipo' => 'departamento', 'nombre' => 'Operaciones']);

        $libro = fn (string $marca) => $this->excel([
            'T_Flujo' => ['RUC empresa', [
                ['B' => '20100000017', 'D' => '2026-11', 'G' => 'Entrada', 'H' => 'Ventas', 'K' => 500, 'F' => 'overshark'],   // marca existente
                ['B' => '20100000017', 'D' => '2026-11', 'G' => 'Salida', 'H' => 'Gastos fijos', 'K' => 80, 'F' => 'Administración'], // centro de costo nuevo
            ]],
            'RH_Dotacion' => ['RUC empresa', [
                ['B' => '20100000017', 'D' => '2026-11', 'F' => 'operaciones', 'G' => $marca, 'H' => 'Planilla', 'I' => 4],
                ['B' => '20100000017', 'D' => '2026-11', 'F' => 'Legal', 'H' => 'Honorarios', 'I' => 1],                                // área nueva
            ]],
        ]);

        // Marca que no existe → error claro, y la simulación no deja nada creado.
        $r = $this->como('gerencia')->post('/api/importaciones', ['archivo' => $libro('Marca inventada'), 'simular' => 1], ['Accept' => 'application/json']);
        $r->assertOk()->assertJsonPath('ok', false);
        $this->assertStringContainsString('no está registrada', json_encode($r->json('hojas'), JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, Flujo::count());
        $this->assertDatabaseMissing('catalogos', ['nombre' => 'Legal']);

        $r = $this->como('gerencia')->post('/api/importaciones', ['archivo' => $libro('Overshark')], ['Accept' => 'application/json']);
        $r->assertOk()->assertJsonPath('ok', true)->assertJsonPath('total_creadas', 4);
        $this->assertSame('Overshark', Flujo::where('categoria', 'Ventas')->first()->marca);
        $this->assertSame('Administración', Flujo::where('categoria', 'Gastos fijos')->first()->centro_costo);
        $this->assertSame(['Legal', 'Operaciones'], Dotacion::all()->pluck('area')->sort()->values()->all());
        $this->assertSame(1, ItemCatalogo::where('nombre', 'Operaciones')->count());   // no se duplicó

        // Revertir el lote también quita lo que creó (el catálogo) y deja lo que ya existía.
        $this->como('gerencia')->postJson('/api/importaciones/'.$r->json('importacion_id').'/revertir')->assertOk();
        $this->assertDatabaseMissing('catalogos', ['nombre' => 'Legal']);
        $this->assertDatabaseHas('catalogos', ['nombre' => 'Operaciones']);
    }
}

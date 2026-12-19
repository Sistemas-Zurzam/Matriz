<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Persona;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/** Una persona es una sola fila aunque sea socia de varias empresas; el socio apunta a ella, no repite su nombre. */
class PersonasTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol]), 'api');
    }

    private function empresa(string $ruc): Empresa
    {
        return Empresa::forceCreate(['ruc' => $ruc, 'razon_social' => "EMPRESA $ruc"]);
    }

    public function test_la_misma_persona_en_varias_empresas_es_una_sola_fila(): void
    {
        $a = $this->empresa('20100000001');
        $b = $this->empresa('20100000002');
        Socio::forceCreate(['empresa_id' => $a->id, 'socio' => 'Ana Pérez', 'tipo_persona' => 'Natural', 'participacion_directa' => 60]);
        Socio::forceCreate(['empresa_id' => $b->id, 'socio' => '  ana   PÉREZ ', 'participacion_directa' => 100]);   // mismo nombre, otra grafía

        $this->assertSame(1, Persona::count());
        $this->assertSame(2, Socio::where('persona_id', Persona::first()->id)->count());
        $this->assertSame('Ana Pérez', Socio::where('empresa_id', $b->id)->first()->socio);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('socios', 'socio'));

        // Mismo nombre pero de tipo distinto = otra persona.
        Socio::forceCreate(['empresa_id' => $b->id, 'socio' => 'Ana Pérez', 'tipo_persona' => 'Jurídica', 'participacion_directa' => 0]);
        $this->assertSame(2, Persona::count());
    }

    public function test_la_ficha_recibe_y_devuelve_socios_por_nombre_y_no_repite_personas(): void
    {
        $g = $this->como('gerencia');
        $base = ['razon_social' => 'UNO SAC', 'socios' => [['socio' => 'Ana Pérez', 'tipo_persona' => 'Natural', 'participacion_directa' => 60], ['socio' => 'Luis Rojas', 'participacion_directa' => 40]]];
        $id = $g->postJson('/api/empresas', $base + ['ruc' => '20100000011'])->assertCreated()->json('id');
        $g->postJson('/api/empresas', ['razon_social' => 'DOS SAC', 'ruc' => '20100000012', 'socios' => [['socio' => 'ana pérez', 'participacion_directa' => 100]]])->assertCreated();
        $this->assertSame(2, Persona::count());

        $filas = $g->getJson("/api/socios?empresa_id={$id}")->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['Ana Pérez', 'Luis Rojas'], array_column($filas, 'socio'));
        $this->assertContains('Natural', array_column($filas, 'tipo_persona'));
        $g->getJson('/api/socios?buscar=rojas')->assertJsonCount(1, 'data');

        // Un socio repetido en la misma lista se rechaza con un mensaje claro.
        $g->postJson('/api/empresas', ['razon_social' => 'TRES SAC', 'ruc' => '20100000013', 'socios' => [['socio' => 'Ana', 'participacion_directa' => 30], ['socio' => 'ANA', 'participacion_directa' => 30]]])
            ->assertStatus(422)->assertJsonValidationErrors('socios');

        // Cambiar el nombre de un socio en una empresa lo enlaza a otra persona y no renombra a la de las demás empresas.
        $ana = collect($filas)->firstWhere('socio', 'Ana Pérez');
        $g->putJson("/api/empresas/{$id}", ['socios' => [['id' => $ana['id'], 'socio' => 'Carla Díaz', 'participacion_directa' => 60], ['socio' => 'Luis Rojas', 'participacion_directa' => 40]]])->assertOk();
        $this->assertSame('Ana Pérez', Socio::whereHas('empresa', fn ($q) => $q->where('ruc', '20100000012'))->first()->socio);
        $bitacora = \App\Models\Auditoria::where('accion', 'editar')->where('recurso', 'socios')->where('registro_id', $ana['id'])->first();
        $this->assertSame(['antes' => 'Ana Pérez', 'despues' => 'Carla Díaz'], $bitacora->detalle['socio']);
    }

    public function test_un_socio_que_es_empresa_del_grupo_no_crea_persona(): void
    {
        $g = $this->como('gerencia');
        $socia = $this->empresa('20100000021');
        $g->postJson('/api/empresas', ['razon_social' => 'HIJA SAC', 'ruc' => '20100000022', 'socios' => [['socio' => 'LO QUE SEA', 'socio_empresa_id' => $socia->id, 'participacion_directa' => 100]]])->assertCreated();
        $s = Socio::first();
        $this->assertNull($s->persona_id);
        $this->assertSame('EMPRESA 20100000021', $s->socio);   // el nombre sale de la empresa, no de lo escrito
        $this->assertSame('Jurídica', $s->tipo_persona);
        $this->assertSame(0, Persona::count());
    }

    public function test_documento_de_identidad_es_unico_y_solo_gerencia_escribe_personas(): void
    {
        $this->como('gerencia')->postJson('/api/personas', ['nombre' => 'Ana Pérez', 'tipo_persona' => 'Natural', 'documento_identidad' => '45678912'])->assertCreated();
        $this->como('gerencia')->postJson('/api/personas', ['nombre' => 'Otra Ana', 'documento_identidad' => '45678912'])->assertStatus(422)->assertJsonValidationErrors('documento_identidad');
        $this->como('tesoreria')->postJson('/api/personas', ['nombre' => 'X'])->assertForbidden();
        $this->como('tesoreria')->getJson('/api/personas')->assertOk();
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

    public function test_la_importacion_reutiliza_personas_rechaza_duplicados_y_al_revertir_quita_las_que_creo(): void
    {
        $a = $this->empresa('20100000001');
        $this->empresa('20100000002');
        $existente = Persona::resolver('Ana Pérez', 'Natural');

        $libro = fn (array $filas) => $this->excel(['Socios' => ['RUC', $filas]]);
        $filas = [
            ['B' => '20100000001', 'D' => 'ana pérez', 'E' => 'Natural', 'F' => 50, 'J' => '01/01/2025'],
            ['B' => '20100000002', 'D' => 'Ana Pérez', 'E' => 'Natural', 'F' => 100, 'J' => '01/01/2025'],
            ['B' => '20100000001', 'D' => 'Nuevo Socio', 'E' => 'Natural', 'F' => 50, 'J' => '01/01/2025'],
        ];
        $r = $this->como('gerencia')->post('/api/importaciones', ['archivo' => $libro($filas)], ['Accept' => 'application/json']);
        $r->assertOk()->assertJsonPath('ok', true)->assertJsonPath('total_creadas', 3);
        $this->assertSame(2, Persona::count());                       // Ana ya existía; solo se creó «Nuevo Socio»
        $this->assertSame(2, Socio::where('persona_id', $existente->id)->count());

        // La misma fila otra vez es un duplicado, aunque el nombre venga con otra grafía.
        $r2 = $this->como('gerencia')->post('/api/importaciones', ['archivo' => $libro([$filas[0]]), 'simular' => 1], ['Accept' => 'application/json']);
        $r2->assertOk()->assertJsonPath('ok', false);
        $this->assertStringContainsString('duplicado', json_encode($r2->json('hojas'), JSON_UNESCAPED_UNICODE));

        $this->como('gerencia')->postJson('/api/importaciones/'.$r->json('importacion_id').'/revertir')->assertOk();
        $this->assertSame(0, Socio::count());
        $this->assertSame(1, Persona::count());                       // se quitó la que creó la carga; la que ya existía se queda
        $this->assertSame('Ana Pérez', Persona::first()->nombre);
    }
}

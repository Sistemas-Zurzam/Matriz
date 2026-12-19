<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Socio;
use App\Models\TransferenciaInterna;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmpresasModuloTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol]), 'api');
    }

    private function empresas(): array
    {
        return [Empresa::forceCreate(['ruc' => '20100000001', 'razon_social' => 'LIVEX SAC']),
            Empresa::forceCreate(['ruc' => '20100000002', 'razon_social' => 'TEXAJO SAC'])];
    }

    public function test_socios_marcas_y_catalogos_no_aparecen_en_el_menu_pero_si_en_el_esquema(): void
    {
        $this->como('tesoreria')->getJson('/api/auth/me')->assertJsonMissing(['socios'])->assertJsonMissing(['marcas']);
        $e = $this->como('tesoreria')->getJson('/api/esquema')->json();
        $this->assertArrayHasKey('socios', $e);
        $this->assertNotContains('crear', $e['socios']['acciones']);
        $this->assertContains('crear', $e['catalogos']['acciones']);
        $this->assertFalse($e['catalogos']['valida']);
    }

    public function test_solo_gerencia_registra_socios_y_marcas_pero_cualquiera_agrega_catalogos(): void
    {
        [$a] = $this->empresas();
        $socio = ['empresa_id' => $a->id, 'socio' => 'Socio A', 'participacion_directa' => 70, 'tipo_persona' => 'Natural'];
        $this->como('tesoreria')->postJson('/api/socios', $socio)->assertForbidden();
        $this->como('gerencia')->postJson('/api/socios', $socio)->assertCreated();
        $this->como('gerencia')->postJson('/api/socios', array_merge($socio, ['participacion_directa' => 140]))->assertStatus(422);
        $this->como('tesoreria')->postJson('/api/marcas', ['nombre' => 'X', 'empresa_id' => $a->id])->assertForbidden();
        $this->como('gerencia')->postJson('/api/marcas', ['nombre' => 'Overshark', 'empresa_id' => $a->id])->assertCreated();
        $this->como('gerencia')->postJson('/api/marcas', ['nombre' => 'Overshark', 'empresa_id' => $a->id])->assertStatus(422);

        $this->como('rrhh')->postJson('/api/catalogos', ['tipo' => 'departamento', 'nombre' => 'Marketing'])->assertCreated();
        $this->como('rrhh')->postJson('/api/catalogos', ['tipo' => 'departamento', 'nombre' => 'Marketing'])->assertStatus(422);
        $this->como('rrhh')->postJson('/api/catalogos', ['tipo' => 'centro_costo', 'nombre' => 'Marketing'])->assertCreated();   // otro tipo, mismo nombre: permitido
    }

    public function test_catalogos_no_se_validan(): void
    {
        $id = $this->como('rrhh')->postJson('/api/catalogos', ['tipo' => 'departamento', 'nombre' => 'Ventas'])->json('id');
        $this->como('gerencia')->postJson("/api/catalogos/$id/validar")->assertNotFound();
    }

    public function test_busqueda_por_texto_y_por_razon_social(): void
    {
        [$a, $b] = $this->empresas();
        Socio::forceCreate(['empresa_id' => $a->id, 'socio' => 'Juan Pérez']);
        Socio::forceCreate(['empresa_id' => $b->id, 'socio' => 'María Gómez']);
        $g = $this->como('gerencia');
        $this->assertCount(1, $g->getJson('/api/socios?buscar=Pérez')->json('data'));
        $this->assertCount(1, $g->getJson('/api/socios?buscar=TEXAJO')->json('data'), 'busca también por razón social de la empresa');
        $this->assertCount(2, $g->getJson('/api/socios?buscar=SAC')->json('data'));
        $this->assertCount(0, $g->getJson('/api/socios?buscar=%25')->json('data'), 'el % se toma literal, no como comodín');
    }

    public function test_exportar_excel_respeta_permisos_y_filtros(): void
    {
        [$a, $b] = $this->empresas();
        $this->como('rrhh')->get('/api/bancos/exportar')->assertForbidden();
        $r = $this->como('gerencia')->get('/api/empresas/exportar?buscar=TEXAJO');
        $r->assertOk();
        $this->assertStringContainsString('spreadsheetml', $r->headers->get('content-type'));
        $ruta = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        file_put_contents($ruta, $r->streamedContent());
        $h = \PhpOffice\PhpSpreadsheet\IOFactory::load($ruta)->getActiveSheet();
        $this->assertSame('RUC', $h->getCell('A1')->getValue());
        $this->assertSame('TEXAJO SAC', $h->getCell('B2')->getValue());
        $this->assertNull($h->getCell('A3')->getValue(), 'solo la fila filtrada');
    }

    public function test_relaciones_entre_empresas_desde_transferencias(): void
    {
        [$a, $b] = $this->empresas();
        foreach ([['R1', 100], ['R2', 50]] as [$ref, $imp]) {
            TransferenciaInterna::forceCreate(['referencia' => $ref, 'fecha' => '2026-12-01', 'empresa_origen_id' => $a->id, 'empresa_destino_id' => $b->id, 'tipo' => 'Préstamo', 'importe' => $imp]);
        }
        $r = $this->como('gerencia')->getJson('/api/relaciones')->assertOk();
        $this->assertEquals(150, $r->json('transferencias.0.importe'));
        $this->assertEquals(2, $r->json('transferencias.0.movimientos'));
        $this->assertSame([], $this->como('rrhh')->getJson('/api/relaciones')->json('transferencias'));
    }

    public function test_ficha_completa_campos_secciones_y_autoria(): void
    {
        $g = $this->como('gerencia');
        $id = $g->postJson('/api/empresas', [
            'ruc' => '20100000009', 'razon_social' => 'TEXAJO SAC', 'condicion_tributaria' => 'Habido', 'gerente' => 'Gerente X', 'sedes' => 'Lima',
            'servicios_presta' => 'Producción textil', 'costo_adm_mensual' => 12000, 'costo_tributario_mensual' => 3200, 'costo_laboral_mensual' => 5200,
            'estado_operativo' => 'Operativa', 'fecha_ultima_revision' => '2026-10-02',
        ])->assertCreated()->json('id');
        $g->postJson('/api/empresas', ['ruc' => '20100000008', 'razon_social' => 'X SAC', 'condicion_tributaria' => 'Inventada'])->assertStatus(422);

        $fila = $g->getJson('/api/empresas')->json('data.0');
        $this->assertSame($id, $fila['id']);
        $this->assertNotNull($fila['creador']['name'], 'la lista informa quién registró');
        $this->assertNull($fila['validador']);

        $esq = $g->getJson('/api/esquema')->json('empresas.campos');
        $secciones = array_values(array_unique(array_column($esq, 'seccion')));
        $this->assertSame(['Identificación', 'Situación tributaria y laboral', 'Representación y domicilio', 'Operación del grupo', 'Costos de estructura (mensual)', 'Revisión', 'Sustento y observaciones'], $secciones);
        $tipos = array_column($esq, 'tipo', 'clave');
        $this->assertSame('largo', $tipos['servicios_presta']);
        $this->assertSame('select', $tipos['condicion_tributaria']);
        $this->assertSame('Sustento y observaciones', end($esq)['seccion']);
    }

    public function test_sustento_adjunta_descarga_valida_tipo_y_respeta_permisos(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        [$a] = $this->empresas();
        $pdf = \Illuminate\Http\UploadedFile::fake()->create('ficha ruc.pdf', 200, 'application/pdf');

        $this->como('rrhh')->post("/api/empresas/{$a->id}/sustento", ['archivo' => $pdf], ['Accept' => 'application/json'])->assertForbidden();

        $g = $this->como('gerencia');
        $g->post("/api/empresas/{$a->id}/sustento", ['archivo' => \Illuminate\Http\UploadedFile::fake()->create('virus.exe', 10)], ['Accept' => 'application/json'])->assertStatus(422);
        $g->post("/api/empresas/{$a->id}/sustento", ['archivo' => \Illuminate\Http\UploadedFile::fake()->create('grande.pdf', 11000, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);

        $r = $g->post("/api/empresas/{$a->id}/sustento", ['archivo' => $pdf], ['Accept' => 'application/json'])->assertOk();
        $this->assertTrue($r->json('tiene_archivo'));
        $this->assertSame('ficha ruc.pdf', $r->json('sustento_nombre'));
        $this->assertArrayNotHasKey('sustento_archivo', $r->json());
        $ruta = $a->fresh()->getRawOriginal('sustento_archivo');
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($ruta);

        $this->como('tesoreria')->get("/api/empresas/{$a->id}/sustento")->assertOk()->assertDownload('ficha ruc.pdf');

        $g = $this->como('gerencia');
        $g->delete("/api/empresas/{$a->id}/sustento")->assertOk();
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($ruta);
        $g->get("/api/empresas/{$a->id}/sustento")->assertNotFound();
    }

    public function test_historial_del_registro_y_validacion_devuelve_autores(): void
    {
        $crea = User::factory()->create(['role' => 'gerencia']);
        $valida = User::factory()->create(['role' => 'gerencia']);
        $id = $this->actingAs($crea, 'api')->postJson('/api/empresas', ['ruc' => '20100000009', 'razon_social' => 'HIST SAC'])->assertCreated()->json('id');
        $this->actingAs($crea, 'api')->putJson("/api/empresas/{$id}", ['gerente' => 'Ana'])->assertOk();
        $this->actingAs($crea, 'api')->postJson("/api/empresas/{$id}/validar")->assertForbidden();
        $r = $this->actingAs($valida, 'api')->postJson("/api/empresas/{$id}/validar")->assertOk();
        $this->assertSame($valida->name, $r->json('validador.name'));
        $this->assertSame($crea->name, $r->json('creador.name'));
        $h = $this->actingAs($valida, 'api')->getJson("/api/empresas/{$id}/historial")->assertOk()->json();
        $this->assertSame(['validar', 'editar', 'crear'], array_column($h, 'accion'));
        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api')->getJson("/api/empresas/{$id}/historial")->assertOk();
        $this->actingAs(User::factory()->create(['role' => 'tesoreria']), 'api')->getJson("/api/bancos/99999/historial")->assertNotFound();
    }

    public function test_socios_se_registran_con_la_empresa_y_se_sincronizan(): void
    {
        $g = $this->como('gerencia');
        $base = ['ruc' => '20100000077', 'razon_social' => 'CON SOCIOS SAC'];
        $g->postJson('/api/empresas', $base + ['socios' => [['socio' => 'A', 'participacion_directa' => 70], ['socio' => 'B', 'participacion_directa' => 40]]])
            ->assertStatus(422)->assertJsonValidationErrors('socios');
        $this->assertDatabaseMissing('empresas', ['ruc' => '20100000077']);

        $id = $g->postJson('/api/empresas', $base + ['socios' => [['socio' => 'A', 'tipo_persona' => 'Natural', 'participacion_directa' => 60, 'cargo' => 'Gerente'], ['socio' => 'B', 'participacion_directa' => 40]]])
            ->assertCreated()->json('id');
        $this->assertSame(2, Socio::where('empresa_id', $id)->count());

        $a = Socio::llamado('A')->first();
        $g->putJson("/api/empresas/{$id}", ['socios' => [['id' => $a->id, 'socio' => 'A', 'participacion_directa' => 80], ['socio' => 'C', 'participacion_directa' => 20]]])->assertOk();
        $this->assertEqualsCanonicalizing(['A', 'C'], Socio::where('empresa_id', $id)->get()->pluck('socio')->all());
        $this->assertEquals(80, $a->fresh()->participacion_directa);

        // Sin la clave «socios» no se toca nada.
        $g->putJson("/api/empresas/{$id}", ['gerente' => 'Ana'])->assertOk();
        $this->assertSame(2, Socio::where('empresa_id', $id)->count());

        // Un socio validado no se modifica ni se borra.
        $a->forceFill(['estado' => 'Validado'])->save();
        $g->putJson("/api/empresas/{$id}", ['socios' => [['id' => $a->id, 'socio' => 'CAMBIADO', 'participacion_directa' => 10]]])->assertOk();
        $this->assertSame('A', $a->fresh()->socio);
        $this->assertSame(1, Socio::where('empresa_id', $id)->count());

        $this->como('tesoreria')->getJson('/api/auth/me')->assertOk();
    }

    public function test_seeder_livex_carga_la_ficha_y_no_duplica(): void
    {
        $this->seed(\Database\Seeders\LivexSeeder::class);
        $this->seed(\Database\Seeders\LivexSeeder::class);
        $e = Empresa::where('ruc', '20900000101')->firstOrFail();
        $this->assertSame(1, Empresa::count());
        $this->assertSame(4, \App\Models\Marca::where('empresa_id', $e->id)->count());
        $this->assertEquals(100, Socio::where('empresa_id', $e->id)->sum('participacion_directa'));
        $this->assertSame(2, Socio::where('empresa_id', $e->id)->count());
        $this->assertSame('Registrado', $e->estado);
    }

    public function test_seeder_de_las_siete_empresas_no_duplica_y_arma_la_cadena(): void
    {
        $this->seed(\Database\Seeders\EmpresasSeeder::class);
        $this->seed(\Database\Seeders\EmpresasSeeder::class);
        $this->assertSame(7, Empresa::count());
        $this->assertSame(['LIVEX AGENCY', 'TEXAJO', 'ZAZU', 'AGENTO', 'OVERSHARK PERU', 'IMPORT', 'OUTSOURCING'], Empresa::orderBy('ruc')->pluck('nombre_comercial')->all());
        $this->assertSame(7, Socio::count());
        $zazu = Empresa::where('nombre_comercial', 'ZAZU')->first();
        $this->assertSame(Empresa::where('ruc', '20900000101')->value('id'), Socio::where('empresa_id', $zazu->id)->whereNotNull('socio_empresa_id')->value('socio_empresa_id'));
        $this->assertEquals(60, Socio::where('empresa_id', Empresa::where('nombre_comercial', 'AGENTO')->value('id'))->sum('participacion_directa'));
    }

    public function test_marcas_viven_solo_en_su_tabla_y_la_ficha_las_recibe_como_lista(): void
    {
        $g = $this->como('gerencia');
        $a = $g->postJson('/api/empresas', ['ruc' => '20100000031', 'razon_social' => 'UNO SAC', 'marcas' => 'Overshark, Box Prime, overshark'])->assertCreated();
        $this->assertSame('Overshark, Box Prime', $a->json('marcas'));
        $this->assertSame(2, \App\Models\Marca::count());
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('empresas', 'marcas'));

        $id = $a->json('id');
        $g->putJson("/api/empresas/{$id}", ['marcas' => 'Box Prime, BRAVOS'])->assertOk()->assertJsonPath('marcas', 'Box Prime, BRAVOS');
        $this->assertEqualsCanonicalizing(['Box Prime', 'BRAVOS'], \App\Models\Marca::pluck('nombre')->all());
        $g->putJson("/api/empresas/{$id}", ['gerente' => 'Ana'])->assertOk()->assertJsonPath('marcas', 'Box Prime, BRAVOS');   // sin «marcas» no se toca

        // Una marca no puede pertenecer a dos razones sociales; y no queda nada a medias.
        $g->postJson('/api/empresas', ['ruc' => '20100000032', 'razon_social' => 'DOS SAC', 'marcas' => 'Nueva, BRAVOS'])->assertStatus(422)->assertJsonValidationErrors('marcas');
        $this->assertDatabaseMissing('empresas', ['ruc' => '20100000032']);
        $this->assertDatabaseMissing('marcas', ['nombre' => 'Nueva']);

        $g->getJson('/api/empresas?buscar=bravos')->assertJsonCount(1, 'data');
        $h = $g->getJson("/api/empresas/{$id}/historial")->json();
        $this->assertSame(['antes' => 'Overshark, Box Prime', 'despues' => 'Box Prime, BRAVOS'], $h[1]['detalle']['marcas']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Banco;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AlcanceAlertasTest extends TestCase
{
    use RefreshDatabase;

    private function empresas(): array
    {
        return [Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']), Empresa::forceCreate(['ruc' => '20100000025', 'razon_social' => 'TEXAJO SAC'])];
    }

    public function test_usuario_con_empresas_asignadas_solo_ve_y_registra_esas(): void
    {
        [$a, $b] = $this->empresas();
        foreach ([$a, $b] as $e) {
            Banco::forceCreate(['empresa_id' => $e->id, 'fecha_corte' => '2026-12-16', 'banco' => 'BCP', 'saldo_libros' => 100, 'saldo_extracto' => 100, 'fondos_restringidos' => 0]);
        }
        $t = User::factory()->create(['role' => 'tesoreria']);
        $g = User::factory()->create(['role' => 'gerencia']);

        // Sin empresas asignadas ve todo.
        $this->actingAs($t, 'api')->getJson('/api/bancos')->assertJsonCount(2, 'data');

        $this->actingAs($g, 'api')->putJson("/api/usuarios/{$t->id}/empresas", ['empresas' => [$a->id]])->assertOk();
        $this->actingAs($t, 'api')->getJson('/api/bancos')->assertJsonCount(1, 'data')->assertJsonPath('data.0.empresa_id', $a->id);
        $this->actingAs($t, 'api')->getJson('/api/empresas')->assertJsonCount(1, 'data');
        $idAjeno = Banco::where('empresa_id', $b->id)->value('id');
        $this->actingAs($t, 'api')->getJson("/api/bancos/{$idAjeno}")->assertNotFound();
        $this->actingAs($t, 'api')->getJson("/api/bancos/{$idAjeno}/historial")->assertNotFound();
        $this->actingAs($t, 'api')->postJson('/api/bancos', ['empresa_id' => $b->id, 'fecha_corte' => '2026-12-17', 'banco' => 'BBVA'])->assertForbidden();
        $this->actingAs($t, 'api')->postJson('/api/bancos', ['empresa_id' => $a->id, 'fecha_corte' => '2026-12-16', 'banco' => 'BBVA', 'saldo_libros' => 100, 'saldo_extracto' => 100, 'fondos_restringidos' => 0])->assertCreated();
        // El panel suma solo lo suyo.
        $this->actingAs($t, 'api')->getJson('/api/panel')->assertJsonPath('liquidez.monto', 200);

        // Gerencia no se limita; una lista vacía devuelve el acceso por rol.
        $this->actingAs($g, 'api')->putJson("/api/usuarios/{$g->id}/empresas", ['empresas' => [$a->id]])->assertStatus(422);
        $this->actingAs($g, 'api')->getJson('/api/bancos')->assertJsonCount(3, 'data');
        $this->actingAs($g, 'api')->putJson("/api/usuarios/{$t->id}/empresas", ['empresas' => []])->assertOk();
        $this->actingAs($t, 'api')->getJson('/api/bancos')->assertJsonCount(3, 'data');
        $this->actingAs($t, 'api')->putJson("/api/usuarios/{$t->id}/empresas", ['empresas' => []])->assertForbidden();
    }

    public function test_alertas_de_revision_licencias_y_ruc(): void
    {
        $hoy = now();
        Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'A SAC', 'fecha_ultima_revision' => $hoy->copy()->subDays(120)->toDateString(), 'licencias_vence' => $hoy->copy()->addDays(10)->toDateString(), 'estado_ruc' => 'Suspensión temporal']);
        Empresa::forceCreate(['ruc' => '20100000025', 'razon_social' => 'B SAC', 'fecha_ultima_revision' => $hoy->copy()->subDays(10)->toDateString(), 'licencias_vence' => $hoy->copy()->subDays(3)->toDateString(), 'condicion_tributaria' => 'No habido']);
        Empresa::forceCreate(['ruc' => '20100000033', 'razon_social' => 'C SAC', 'fecha_ultima_revision' => $hoy->copy()->subDays(5)->toDateString(), 'licencias_vence' => $hoy->copy()->addDays(200)->toDateString(), 'estado_ruc' => 'Activo']);
        Empresa::forceCreate(['ruc' => '20100000041', 'razon_social' => 'D SAC']);

        $a = $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api')->getJson('/api/panel')->assertOk()->json('alertas');
        $this->assertSame(1, $a['sin_revision']);
        $this->assertSame(5, $a['total']);
        $detalles = collect($a['items'])->map(fn ($x) => $x['empresa'].': '.$x['detalle'])->all();
        $this->assertContains('A SAC: Estado del RUC: Suspensión temporal', $detalles);
        $this->assertContains('B SAC: Licencia vencida hace 3 días', $detalles);
        $this->assertContains('B SAC: Condición tributaria: No habido', $detalles);
        $this->assertContains('A SAC: La licencia vence en 10 días', $detalles);
        $this->assertContains('A SAC: Última revisión hace 120 días', $detalles);
        $this->assertSame('alta', $a['items'][0]['nivel']);
        $this->assertNotContains('C SAC', collect($a['items'])->pluck('empresa')->all());
    }

    public function test_lee_la_ficha_ruc_en_pdf_y_solo_la_sugiere(): void
    {
        $pdf = new UploadedFile(base_path('tests/fixtures/ficha_ruc.pdf'), 'ficha.pdf', 'application/pdf', null, true);
        $r = $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api')->post('/api/empresas/leer-ruc', ['archivo' => $pdf], ['Accept' => 'application/json'])->assertOk()->json();
        $this->assertSame('20131312955', $r['campos']['ruc']);
        $this->assertSame('Activo', $r['campos']['estado_ruc']);
        $this->assertSame('Habido', $r['campos']['condicion_tributaria']);
        $this->assertSame('1993-03-05', $r['campos']['fecha_constitucion']);
        $this->assertStringContainsString('GARCILASO', $r['campos']['domicilio_fiscal']);
        $this->assertSame([], $r['avisos']);
        $this->assertSame(0, Empresa::count());   // solo sugiere, no registra

        $this->actingAs(User::factory()->create(['role' => 'rrhh']), 'api')->post('/api/empresas/leer-ruc', ['archivo' => $pdf], ['Accept' => 'application/json'])->assertForbidden();
        $txt = UploadedFile::fake()->create('x.txt', 5, 'text/plain');
        $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api')->post('/api/empresas/leer-ruc', ['archivo' => $txt], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_un_socio_puede_ser_otra_empresa_del_grupo(): void
    {
        [$a, $b] = $this->empresas();
        $g = $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api');
        $g->putJson("/api/empresas/{$b->id}", ['socios' => [['socio' => 'LIVEX SAC', 'socio_empresa_id' => $a->id, 'tipo_persona' => 'Jurídica', 'participacion_directa' => 100]]])->assertOk();
        $this->assertDatabaseHas('socios', ['empresa_id' => $b->id, 'socio_empresa_id' => $a->id]);
        $g->putJson("/api/empresas/{$b->id}", ['socios' => [['socio' => 'TEXAJO SAC', 'socio_empresa_id' => $b->id, 'participacion_directa' => 50]]])->assertStatus(422)->assertJsonValidationErrors('socios.0.socio_empresa_id');
    }
}

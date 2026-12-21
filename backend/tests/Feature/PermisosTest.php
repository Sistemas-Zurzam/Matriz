<?php

namespace Tests\Feature;

use App\Models\Banco;
use App\Models\Empresa;
use App\Models\ItemCatalogo;
use App\Models\Rol;
use App\Models\Socio;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Perfiles editables con permisos por módulo: qué puede ver, registrar, editar, eliminar, validar y exportar cada usuario. */
class PermisosTest extends TestCase
{
    use RefreshDatabase;

    private function como(string $rol, array $extra = []): static
    {
        return $this->actingAs(User::factory()->create(['role' => $rol] + $extra), 'api');
    }

    private function perfil(array $permisos, string $nombre = 'Perfil de prueba'): Rol
    {
        $r = $this->como('gerencia')->postJson('/api/roles', ['nombre' => $nombre, 'permisos' => $permisos])->assertCreated();

        return Rol::findOrFail($r->json('id'));
    }

    private function empresa(): Empresa
    {
        return Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'LIVEX SAC']);
    }

    public function test_los_tres_perfiles_originales_conservan_sus_permisos(): void
    {
        $t = $this->como('tesoreria')->getJson('/api/esquema')->json();
        $this->assertEqualsCanonicalizing(['ver', 'crear', 'editar', 'eliminar', 'exportar'], $t['bancos']['acciones']);
        $this->assertSame(['ver', 'exportar'], $t['empresas']['acciones']);
        $this->assertArrayNotHasKey('dotacion', $t);
        $g = $this->como('gerencia')->getJson('/api/esquema')->json();
        $this->assertContains('validar', $g['bancos']['acciones']);
        $this->assertNotContains('validar', $g['catalogos']['acciones']);      // los catálogos no pasan por validación
    }

    public function test_un_perfil_nuevo_define_que_ve_y_que_no(): void
    {
        $rol = $this->perfil(['bancos' => ['ver'], 'deudas' => ['ver', 'crear']]);
        $c = $this->como($rol->clave);
        $empresa = $this->empresa();
        $c->getJson('/api/bancos')->assertOk();
        $c->getJson('/api/deudas')->assertOk();
        $c->getJson('/api/flujos')->assertForbidden();                         // módulo no concedido
        $c->getJson('/api/dotacion')->assertForbidden();
        $c->getJson('/api/empresas')->assertOk();                              // todo perfil con permisos ve Empresas y catálogos
        $this->assertSame(['bancos', 'deudas', 'empresas'], collect($c->getJson('/api/auth/me')->json('menu'))->sort()->values()->all());
        $c->getJson('/api/bancos/exportar')->assertForbidden();                // ver no incluye exportar
        $c->postJson('/api/bancos', ['empresa_id' => $empresa->id, 'fecha_corte' => '2026-12-01', 'banco' => 'BCP'])->assertForbidden();   // ver no incluye registrar
        $c->postJson('/api/deudas', ['empresa_id' => $empresa->id, 'acreedor' => 'X', 'capital_pendiente' => 10])->assertCreated();
    }

    public function test_cada_accion_se_comprueba_por_separado(): void
    {
        $e = $this->empresa();
        $b = Banco::forceCreate(['empresa_id' => $e->id, 'fecha_corte' => '2026-12-01', 'banco' => 'BCP']);
        $rol = $this->perfil(['bancos' => ['ver', 'editar']], 'Solo editar');
        $c = $this->como($rol->clave);
        $c->putJson("/api/bancos/{$b->id}", ['banco' => 'BBVA'])->assertOk();
        $c->deleteJson("/api/bancos/{$b->id}")->assertForbidden();
        $c->postJson('/api/bancos', ['empresa_id' => $e->id, 'fecha_corte' => '2026-12-02', 'banco' => 'X'])->assertForbidden();
        $c->postJson("/api/bancos/{$b->id}/validar")->assertForbidden();
        $c->getJson("/api/bancos/{$b->id}/historial")->assertOk();

        $rol2 = $this->perfil(['bancos' => ['ver', 'eliminar']], 'Solo eliminar');
        $this->como($rol2->clave)->deleteJson("/api/bancos/{$b->id}")->assertOk();
    }

    public function test_el_permiso_de_validar_se_asigna_por_modulo_y_sigue_sin_poder_validar_lo_propio(): void
    {
        $e = $this->empresa();
        $rol = $this->perfil(['bancos' => ['ver', 'crear', 'validar'], 'deudas' => ['ver', 'crear']], 'Jefatura de Tesorería');
        $jefa = User::factory()->create(['role' => $rol->clave]);
        $this->actingAs($jefa, 'api');

        $propio = $this->postJson('/api/bancos', ['empresa_id' => $e->id, 'fecha_corte' => '2026-12-01', 'banco' => 'BCP'])->json('id');
        $this->postJson("/api/bancos/{$propio}/validar")->assertForbidden();                    // no valida lo que registró ella
        $deuda = $this->postJson('/api/deudas', ['empresa_id' => $e->id, 'acreedor' => 'X', 'capital_pendiente' => 5])->json('id');
        $this->postJson("/api/deudas/{$deuda}/validar")->assertForbidden();                    // y deudas no se lo permite el perfil

        $otro = Banco::forceCreate(['empresa_id' => $e->id, 'fecha_corte' => '2026-12-02', 'banco' => 'BBVA', 'creado_por' => $this->como('tesoreria')->app['auth']->guard('api')->id()]);
        $this->actingAs($jefa, 'api')->postJson("/api/bancos/{$otro->id}/validar")->assertOk()->assertJsonPath('estado', 'Validado');
        $this->postJson("/api/bancos/{$otro->id}/reabrir", ['motivo' => 'Corregir el saldo en libros'])->assertOk();
        $cat = ItemCatalogo::forceCreate(['tipo' => 'departamento', 'nombre' => 'Legal']);
        $this->postJson("/api/catalogos/{$cat->id}/validar")->assertNotFound();                          // los catálogos no se validan
    }

    public function test_quien_valida_solo_alcanza_las_empresas_que_tiene_asignadas(): void
    {
        $a = $this->empresa();
        $b = Empresa::forceCreate(['ruc' => '20100000025', 'razon_social' => 'OTRA SAC']);
        $rol = $this->perfil(['bancos' => ['ver', 'validar']], 'Validador');
        $u = User::factory()->create(['role' => $rol->clave]);
        $u->empresasAsignadas()->attach($a->id);
        $fuera = Banco::forceCreate(['empresa_id' => $b->id, 'fecha_corte' => '2026-12-01', 'banco' => 'BCP']);
        $dentro = Banco::forceCreate(['empresa_id' => $a->id, 'fecha_corte' => '2026-12-01', 'banco' => 'BCP']);
        $this->actingAs($u, 'api')->postJson("/api/bancos/{$fuera->id}/validar")->assertNotFound();
        $this->postJson("/api/bancos/{$dentro->id}/validar")->assertOk();
    }

    public function test_exportar_es_un_permiso_propio(): void
    {
        $rol = $this->perfil(['flujos' => ['ver', 'exportar']], 'Analista');
        $this->como($rol->clave)->get('/api/flujos/exportar')->assertOk();
        $this->como($rol->clave)->get('/api/bancos/exportar')->assertForbidden();
    }

    public function test_el_perfil_se_edita_y_el_cambio_rige_de_inmediato(): void
    {
        $rol = $this->perfil(['bancos' => ['ver']], 'Cambiante');
        $u = User::factory()->create(['role' => $rol->clave]);
        $this->actingAs($u, 'api')->getJson('/api/deudas')->assertForbidden();
        $this->como('gerencia')->putJson("/api/roles/{$rol->id}", ['nombre' => 'Cambiante', 'permisos' => ['bancos' => ['ver'], 'deudas' => ['ver']]])->assertOk();
        $this->actingAs($u, 'api')->getJson('/api/deudas')->assertOk();
        $this->como('gerencia')->putJson("/api/roles/{$rol->id}", ['nombre' => 'Cambiante', 'permisos' => []])->assertOk();
        $this->actingAs($u, 'api')->getJson('/api/bancos')->assertForbidden();
        $this->assertDatabaseHas('auditoria', ['accion' => 'rol_editado', 'registro_id' => $rol->id]);
    }

    public function test_solo_gerencia_administra_perfiles_y_el_de_gerencia_no_se_toca(): void
    {
        $this->como('tesoreria')->getJson('/api/roles')->assertForbidden();
        $this->como('tesoreria')->postJson('/api/roles', ['nombre' => 'Hack', 'permisos' => []])->assertForbidden();
        $g = $this->como('gerencia');
        $lista = $g->getJson('/api/roles')->assertOk()->json();
        $this->assertContains('gerencia', array_column($lista['roles'], 'clave'));
        $this->assertContains('empresas', array_column($lista['modulos'], 'clave'));
        $this->assertNotContains('socios', array_column($lista['modulos'], 'clave'));          // siguen a Empresas

        $gerencia = Rol::where('clave', 'gerencia')->first();
        $g->putJson("/api/roles/{$gerencia->id}", ['nombre' => 'X', 'permisos' => []])->assertStatus(422);
        $g->deleteJson("/api/roles/{$gerencia->id}")->assertStatus(422);
        $g->postJson('/api/roles', ['nombre' => 'Tesorería', 'permisos' => []])->assertStatus(422)->assertJsonValidationErrors('nombre');   // nombre repetido
    }

    public function test_no_se_elimina_un_perfil_con_usuarios_y_los_usuarios_solo_reciben_perfiles_que_existen(): void
    {
        $rol = $this->perfil(['bancos' => ['ver']], 'Con usuario');
        $g = $this->como('gerencia');
        $uid = $g->postJson('/api/usuarios', ['name' => 'Ana', 'email' => 'ana@zurzam.pe', 'role' => $rol->clave])->assertCreated()->json('id');
        $g->deleteJson("/api/roles/{$rol->id}")->assertStatus(409);
        $g->postJson('/api/usuarios', ['name' => 'Bea', 'email' => 'bea@zurzam.pe', 'role' => 'inventado'])->assertStatus(422);
        $g->putJson("/api/usuarios/{$uid}", ['role' => 'tesoreria'])->assertOk();
        $g->deleteJson("/api/roles/{$rol->id}")->assertOk();
        $this->assertDatabaseMissing('roles', ['id' => $rol->id]);
    }

    public function test_acciones_y_modulos_invalidos_se_descartan_y_ver_va_implicito(): void
    {
        $rol = $this->perfil(['bancos' => ['editar', 'volar'], 'inventado' => ['ver'], 'catalogos' => ['validar']], 'Raro');
        $m = $rol->fresh('permisos')->mapaPermisos();
        $this->assertEqualsCanonicalizing(['ver', 'editar'], $m['bancos']);
        $this->assertArrayNotHasKey('inventado', $m);
        $this->assertSame(['ver'], $m['catalogos']);                      // «validar» no existe en catálogos
        $this->assertSame(['ver'], $m['empresas']);
    }

    public function test_la_sesion_informa_los_permisos_del_usuario(): void
    {
        $r = $this->como('rrhh')->getJson('/api/auth/me')->assertOk();
        $this->assertContains('crear', $r->json('permisos.dotacion'));
        $this->assertArrayNotHasKey('bancos', $r->json('permisos'));
        $this->assertContains('validar', $this->como('gerencia')->getJson('/api/auth/me')->json('permisos.empresas'));
    }

    public function test_los_socios_siguen_los_permisos_de_empresas(): void
    {
        $rol = $this->perfil(['empresas' => ['ver', 'crear']], 'Alta de empresas');
        $c = $this->como($rol->clave);
        $id = $c->postJson('/api/empresas', ['ruc' => '20100000556', 'razon_social' => 'NUEVA SAC', 'socios' => [['socio' => 'Ana', 'participacion_directa' => 100]]])->assertCreated()->json('id');
        $this->assertSame(1, Socio::count());
        $c->postJson('/api/personas', ['nombre' => 'Otra'])->assertCreated();
        $c->putJson("/api/empresas/{$id}", ['gerente' => 'X'])->assertForbidden();
    }

    public function test_el_interruptor_de_consulta_de_tesoreria_da_y_quita_solo_el_ver(): void
    {
        $rol = $this->perfil(['contab-resultados' => ['ver'], 'flujos' => ['ver']], 'Contabilidad de prueba');
        $this->como($rol->clave)->getJson('/api/contabilidad/flujo-efectivo?anio=2026')->assertOk();
        $this->como($rol->clave)->getJson('/api/contabilidad/cruces')->assertForbidden();

        $this->como('gerencia')->putJson("/api/roles/{$rol->id}/consulta-tesoreria", ['activo' => true])->assertOk()->assertJsonPath('consulta_tesoreria', true);
        $mapa = Rol::findOrFail($rol->id)->mapaPermisos();
        foreach (['flujos', 'bancos', 'deudas', 'cobros-pagos'] as $m) {
            $this->assertSame(['ver'], $mapa[$m]);
        }
        $this->assertTrue(collect($this->como('gerencia')->getJson('/api/roles')->json('roles'))->firstWhere('id', $rol->id)['consulta_tesoreria']);

        $this->como('gerencia')->putJson("/api/roles/{$rol->id}/consulta-tesoreria", ['activo' => false])->assertOk();
        $mapa = Rol::findOrFail($rol->id)->mapaPermisos();
        $this->assertSame(['ver'], $mapa['contab-resultados']);
        $this->assertSame([], array_intersect_key($mapa, array_flip(['flujos', 'bancos', 'deudas', 'cobros-pagos'])));
        $this->como($rol->clave)->getJson('/api/contabilidad/flujo-efectivo?anio=2026')->assertForbidden();
    }

    public function test_el_interruptor_no_quita_permisos_de_un_perfil_que_registra_y_solo_lo_usa_gerencia(): void
    {
        $rol = $this->perfil(['bancos' => ['ver', 'crear']], 'Registra bancos');
        $this->como('gerencia')->putJson("/api/roles/{$rol->id}/consulta-tesoreria", ['activo' => true])->assertOk();
        $this->como('gerencia')->putJson("/api/roles/{$rol->id}/consulta-tesoreria", ['activo' => false])->assertStatus(422);
        $this->assertContains('crear', Rol::findOrFail($rol->id)->mapaPermisos()['bancos']);

        $gerencia = Rol::where('clave', 'gerencia')->firstOrFail();
        $this->como('gerencia')->putJson("/api/roles/{$gerencia->id}/consulta-tesoreria", ['activo' => true])->assertStatus(422);
        $this->como($rol->clave)->putJson("/api/roles/{$rol->id}/consulta-tesoreria", ['activo' => false])->assertForbidden();
    }
}

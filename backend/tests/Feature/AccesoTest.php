<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccesoTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol = 'tesoreria', array $extra = []): User
    {
        return User::factory()->create(['role' => $rol, 'password' => 'Clave12345', 'email' => $rol.rand(1, 9999).'@x.com'] + $extra);
    }

    /** En producción cada petición arranca limpia; en tests el guard y JWT recuerdan el token anterior. */
    private function peticionNueva(): static
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('tymon.jwt');
        $this->app->forgetInstance('tymon.jwt.auth');

        return $this;
    }

    private function token(User $u, string $pass = 'Clave12345'): string
    {
        return $this->postJson('/api/auth/login', ['email' => $u->email, 'password' => $pass])->assertOk()->json('access_token');
    }

    public function test_usuario_inactivo_no_entra(): void
    {
        $u = $this->usuario(extra: ['activo' => false]);
        $this->postJson('/api/auth/login', ['email' => $u->email, 'password' => 'Clave12345'])->assertUnauthorized();
    }

    public function test_bloqueo_tras_cinco_intentos_fallidos(): void
    {
        $u = $this->usuario();
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/auth/login', ['email' => $u->email, 'password' => 'mala'])->assertUnauthorized();
        }
        // Ni siquiera la clave correcta entra mientras dure el bloqueo.
        $this->postJson('/api/auth/login', ['email' => $u->email, 'password' => 'Clave12345'])->assertUnauthorized();
        $this->assertTrue($u->fresh()->bloqueado_hasta->isFuture());
        $this->assertDatabaseHas('auditoria', ['accion' => 'cuenta_bloqueada', 'user_id' => $u->id]);
    }

    public function test_desactivar_corta_la_sesion_al_instante(): void
    {
        $g = $this->usuario('gerencia');
        $u = $this->usuario('tesoreria');
        $tokenU = $this->token($u);
        $this->withToken($tokenU)->getJson('/api/auth/me')->assertOk();
        $this->peticionNueva();

        $this->actingAs($g, 'api')->postJson("/api/usuarios/{$u->id}/desactivar")->assertOk();

        $this->peticionNueva();
        $this->withToken($tokenU)->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_reset_invalida_token_y_obliga_a_cambiar_clave(): void
    {
        $g = $this->usuario('gerencia');
        $u = $this->usuario('tesoreria');
        $viejo = $this->token($u);

        $temp = $this->actingAs($g, 'api')->postJson("/api/usuarios/{$u->id}/reset-password")->assertOk()->json('password_temporal');

        $this->peticionNueva();
        $this->withToken($viejo)->getJson('/api/auth/me')->assertUnauthorized();

        $nuevo = $this->token($u, $temp);
        $this->withToken($nuevo)->getJson('/api/bancos')->assertForbidden()->assertJsonPath('codigo', 'cambiar_password');
        $this->withToken($nuevo)->getJson('/api/auth/me')->assertOk()->assertJsonPath('debe_cambiar_password', true)->assertJsonPath('menu', []);

        $final = $this->withToken($nuevo)->postJson('/api/auth/password', [
            'actual' => $temp, 'nueva' => 'NuevaClave2026', 'nueva_confirmation' => 'NuevaClave2026',
        ])->assertOk()->json('access_token');

        $this->peticionNueva();
        $this->withToken($final)->getJson('/api/bancos')->assertOk();
        $this->peticionNueva();
        $this->withToken($nuevo)->getJson('/api/bancos')->assertUnauthorized();
    }

    public function test_clave_nueva_debe_ser_fuerte(): void
    {
        $u = $this->usuario();
        $t = $this->token($u);
        $this->withToken($t)->postJson('/api/auth/password', ['actual' => 'Clave12345', 'nueva' => 'corta', 'nueva_confirmation' => 'corta'])
            ->assertStatus(422)->assertJsonValidationErrors('nueva');
    }

    public function test_gerencia_crea_usuario_y_los_demas_no_administran(): void
    {
        $r = $this->actingAs($this->usuario('gerencia'), 'api')
            ->postJson('/api/usuarios', ['name' => 'Sharon', 'email' => 'sharon@zurzam.pe', 'role' => 'tesoreria'])
            ->assertCreated()->assertJsonPath('debe_cambiar_password', true);
        $this->assertNotEmpty($r->json('password_temporal'));
        $this->assertArrayNotHasKey('password', $r->json());

        $this->actingAs($this->usuario('tesoreria'), 'api')->getJson('/api/usuarios')->assertForbidden();
        $this->actingAs($this->usuario('rrhh'), 'api')->getJson('/api/auditoria')->assertForbidden();
    }

    public function test_no_se_puede_dejar_el_sistema_sin_gerente(): void
    {
        $g = $this->usuario('gerencia');
        $this->actingAs($g, 'api')->postJson("/api/usuarios/{$g->id}/desactivar")->assertStatus(422);
        $this->actingAs($g, 'api')->putJson("/api/usuarios/{$g->id}", ['role' => 'rrhh'])->assertStatus(422);

        $otro = $this->usuario('gerencia');
        $this->actingAs($g, 'api')->postJson("/api/usuarios/{$otro->id}/desactivar")->assertOk();
    }

    public function test_la_bitacora_registra_y_no_se_altera(): void
    {
        $u = $this->usuario();
        $this->postJson('/api/auth/login', ['email' => $u->email, 'password' => 'mala']);
        $this->assertDatabaseHas('auditoria', ['accion' => 'login_fallido', 'user_id' => $u->id]);

        $a = Auditoria::first();
        $this->expectException(\LogicException::class);
        $a->update(['accion' => 'otra']);
    }

    public function test_la_bitacora_no_se_borra(): void
    {
        $u = $this->usuario();
        $this->postJson('/api/auth/login', ['email' => $u->email, 'password' => 'mala']);
        $this->expectException(\LogicException::class);
        Auditoria::first()->delete();
    }

    public function test_cambios_de_registros_quedan_auditados_con_antes_y_despues(): void
    {
        $g = $this->usuario('gerencia');
        $id = $this->actingAs($g, 'api')->postJson('/api/empresas', ['ruc' => '20100000009', 'razon_social' => 'A SAC'])->json('id');
        $this->actingAs($g, 'api')->putJson("/api/empresas/$id", ['razon_social' => 'B SAC'])->assertOk();

        $log = Auditoria::where('accion', 'editar')->first();
        $this->assertSame('A SAC', $log->detalle['razon_social']['antes']);
        $this->assertSame('B SAC', $log->detalle['razon_social']['despues']);
        $this->assertSame($g->id, $log->user_id);
    }

    public function test_login_tiene_limite_de_peticiones(): void
    {
        foreach (range(1, 10) as $i) {
            $this->postJson('/api/auth/login', ['email' => 'nadie@x.com', 'password' => 'x'])->assertUnauthorized();
        }
        $this->postJson('/api/auth/login', ['email' => 'nadie@x.com', 'password' => 'x'])->assertStatus(429);
    }

    public function test_el_listado_de_usuarios_filtra_por_perfil_estado_y_empresa_y_muestra_el_ultimo_ingreso(): void
    {
        $g = $this->usuario('gerencia');
        $a = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'Empresa A']);
        $b = Empresa::forceCreate(['ruc' => '20100000025', 'razon_social' => 'Empresa B']);
        $conA = $this->usuario('tesoreria', ['name' => 'Con A']);
        $conA->empresasAsignadas()->sync([$a->id]);
        $conB = $this->usuario('tesoreria', ['name' => 'Con B']);
        $conB->empresasAsignadas()->sync([$b->id]);
        $inactivo = $this->usuario('contabilidad', ['name' => 'Inactivo', 'activo' => false]);
        Auditoria::registrar('login', userId: $conA->id);

        $this->actingAs($g, 'api');
        $this->getJson('/api/usuarios?rol=contabilidad')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Inactivo');
        $this->getJson('/api/usuarios?estado=inactivos')->assertJsonCount(1, 'data');
        $this->assertSame(['Con A'], collect($this->getJson("/api/usuarios?rol=tesoreria&empresa={$a->id}")->json('data'))->pluck('name')->all());
        $r = $this->getJson('/api/usuarios')->assertJsonPath('resumen.total', 4)->assertJsonPath('resumen.activos', 3);
        $fila = collect($r->json('data'))->firstWhere('name', 'Con A');
        $this->assertNotNull($fila['ultimo_ingreso']);
        $this->assertSame(['Empresa A'], $fila['empresas_nombres']);
        $this->assertNull(collect($r->json('data'))->firstWhere('name', 'Con B')['ultimo_ingreso']);
    }
}

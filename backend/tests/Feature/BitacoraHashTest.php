<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** La bitácora está encadenada con hashes: editar o borrar una entrada, aunque sea directo en la base, se detecta. */
class BitacoraHashTest extends TestCase
{
    use RefreshDatabase;

    private function llenar(): void
    {
        Auditoria::registrar('login', null, null, [], User::factory()->create()->id);
        Auditoria::registrar('crear', 'bancos', 5, ['z' => 1, 'a' => ['y' => 'ñandú', 'b' => 2]]);
        Auditoria::registrar('editar', 'bancos', 5, ['campo' => 'saldo', 'antes' => '10.00', 'despues' => '20.00']);
        Auditoria::registrar('eliminar', 'bancos', 5);
    }

    public function test_la_cadena_es_integra_tras_varias_entradas(): void
    {
        $this->llenar();
        $r = Auditoria::verificar();
        $this->assertTrue($r['integra']);
        $this->assertSame(4, $r['revisadas']);
        $this->assertSame(Auditoria::GENESIS, Auditoria::orderBy('id')->first()->hash_previo);
    }

    public function test_cada_entrada_apunta_al_hash_de_la_anterior(): void
    {
        $this->llenar();
        $filas = DB::table('auditoria')->orderBy('id')->get();
        for ($i = 1; $i < $filas->count(); $i++) {
            $this->assertSame($filas[$i - 1]->hash, $filas[$i]->hash_previo);
        }
    }

    public function test_detecta_una_entrada_modificada(): void
    {
        $this->llenar();
        $id = DB::table('auditoria')->orderBy('id')->skip(2)->value('id');
        DB::table('auditoria')->where('id', $id)->update(['detalle' => json_encode(['campo' => 'saldo', 'antes' => '10.00', 'despues' => '99999.00'])]);
        $r = Auditoria::verificar();
        $this->assertFalse($r['integra']);
        $this->assertSame($id, $r['rota_en']);
    }

    public function test_detecta_una_entrada_borrada_en_medio(): void
    {
        $this->llenar();
        $ids = DB::table('auditoria')->orderBy('id')->pluck('id');
        DB::table('auditoria')->where('id', $ids[1])->delete();
        $r = Auditoria::verificar();
        $this->assertFalse($r['integra']);
        $this->assertSame($ids[2], $r['rota_en']);
    }

    public function test_el_endpoint_solo_lo_ve_gerencia_y_deja_constancia(): void
    {
        $this->llenar();
        $g = User::factory()->create(['role' => 'gerencia']);
        $t = User::factory()->create(['role' => 'tesoreria']);
        $this->actingAs($t, 'api')->getJson('/api/auditoria/verificar')->assertForbidden();
        $this->actingAs($g, 'api')->getJson('/api/auditoria/verificar')->assertOk()->assertJson(['integra' => true, 'revisadas' => 4]);
        $this->assertDatabaseHas('auditoria', ['accion' => 'bitacora_verificada']);
        $this->assertTrue(Auditoria::verificar()['integra']);
    }

    public function test_el_comando_falla_si_la_cadena_esta_rota(): void
    {
        $this->llenar();
        $this->artisan('bitacora:verificar')->assertSuccessful();
        DB::table('auditoria')->orderBy('id')->limit(1)->update(['accion' => 'otra']);
        $this->artisan('bitacora:verificar')->assertFailed();
    }
}

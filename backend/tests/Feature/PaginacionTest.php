<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Todos los listados se paginan en el servidor, de 15 en 15 salvo que se pida otra cosa. */
class PaginacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_los_registros_vienen_de_15_en_15(): void
    {
        $e = Empresa::forceCreate(['ruc' => '20100000017', 'razon_social' => 'Empresa A']);
        for ($i = 1; $i <= 20; $i++) {
            $this->actingAs(User::factory()->create(['role' => 'gerencia']), 'api')->postJson('/api/cobros-pagos', ['empresa_id' => $e->id, 'tipo' => 'Cobrar', 'contraparte' => 'Cliente', 'documento' => "F-$i", 'saldo' => 10])->assertCreated();
        }
        $r = $this->getJson('/api/cobros-pagos')->assertOk();
        $this->assertCount(15, $r->json('data'));
        $this->assertSame(20, $r->json('total'));
        $this->assertCount(5, $this->getJson('/api/cobros-pagos?page=2')->json('data'));
    }

    public function test_alertas_y_usuarios_se_paginan_y_el_resumen_cuenta_todo(): void
    {
        $g = User::factory()->create(['role' => 'gerencia']);
        $this->actingAs($g, 'api');
        for ($i = 0; $i < 18; $i++) {
            Alerta::forceCreate(['tipo' => 'MANUAL', 'titulo' => "Alerta $i", 'estado' => 'Abierta', 'prioridad' => 'Media', 'creado_por' => $g->id, 'clave' => "k$i"]);
        }
        $a = $this->getJson('/api/alertas')->assertOk();
        $this->assertCount(15, $a->json('data'));
        $this->assertSame(18, $a->json('total'));
        $this->assertSame(18, $a->json('resumen.abiertas'));      // el resumen no se limita a la página

        User::factory()->count(20)->create(['role' => 'tesoreria']);
        $u = $this->getJson('/api/usuarios')->assertOk();
        $this->assertCount(15, $u->json('data'));
        $this->assertSame(21, $u->json('total'));
    }
}

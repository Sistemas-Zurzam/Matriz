<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_y_me(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'secret123', 'role' => 'tesoreria']);

        $token = $this->postJson('/api/auth/login', ['email' => 'ana@example.com', 'password' => 'secret123'])
            ->assertOk()->json('access_token');

        $this->withToken($token)->getJson('/api/auth/me')->assertOk()->assertJsonPath('role', 'tesoreria');
    }

    public function test_no_hay_registro_publico(): void
    {
        $this->postJson('/api/auth/register', ['name' => 'X', 'email' => 'x@x.com', 'password' => 'secret123'])
            ->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'x@x.com']);
    }

    public function test_me_requiere_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_login_falla_con_clave_incorrecta(): void
    {
        User::factory()->create(['email' => 'a@b.com']);
        $this->postJson('/api/auth/login', ['email' => 'a@b.com', 'password' => 'x'])->assertUnauthorized();
    }
}

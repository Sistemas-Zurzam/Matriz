<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perfiles (roles) editables con permisos por módulo y acción.
 * `users.role` sigue guardando la clave del perfil. «gerencia» es el perfil del sistema: acceso total, no se edita.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('clave', 40)->unique();
            $t->string('nombre', 80);
            $t->string('descripcion', 255)->nullable();
            $t->boolean('sistema')->default(false);
            $t->timestamps();
        });

        Schema::create('rol_permisos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rol_id')->constrained('roles')->cascadeOnDelete();
            $t->string('modulo', 40);
            $t->string('accion', 20);
            $t->unique(['rol_id', 'modulo', 'accion']);
        });

        $ahora = now();
        $roles = [
            'gerencia' => ['Gerencia', 'Acceso total: valida, administra usuarios y perfiles, ve todas las empresas.', true],
            'tesoreria' => ['Tesorería', 'Bancos, préstamos, cobros y pagos, ingresos y egresos, transferencias internas.', false],
            'rrhh' => ['RR. HH.', 'Dotación, costo de personal y obligaciones laborales.', false],
        ];
        $ids = [];
        foreach ($roles as $clave => [$nombre, $desc, $sistema]) {
            $ids[$clave] = DB::table('roles')->insertGetId(['clave' => $clave, 'nombre' => $nombre, 'descripcion' => $desc, 'sistema' => $sistema, 'created_at' => $ahora, 'updated_at' => $ahora]);
        }

        // Mismos permisos que tenían antes de que fueran editables.
        $todo = ['ver', 'crear', 'editar', 'eliminar', 'exportar'];
        $por = [
            'tesoreria' => ['bancos' => $todo, 'deudas' => $todo, 'cobros-pagos' => $todo, 'flujos' => $todo, 'transferencias-internas' => $todo],
            'rrhh' => ['dotacion' => $todo, 'rh-obligaciones' => $todo],
        ];
        foreach ($por as $clave => $modulos) {
            $modulos += ['empresas' => ['ver', 'exportar'], 'catalogos' => ['ver', 'crear', 'editar', 'eliminar']];
            foreach ($modulos as $modulo => $acciones) {
                foreach ($acciones as $a) {
                    DB::table('rol_permisos')->insert(['rol_id' => $ids[$clave], 'modulo' => $modulo, 'accion' => $a]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rol_permisos');
        Schema::dropIfExists('roles');
    }
};

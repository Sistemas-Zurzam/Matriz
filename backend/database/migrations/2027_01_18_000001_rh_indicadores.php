<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Indicadores mensuales de RR. HH. por empresa (ausentismo y rotación en %), cargados como dato agregado: nunca por persona. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rh_indicadores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->string('periodo', 7);
            $t->decimal('ausentismo', 5, 2)->nullable();
            $t->decimal('rotacion', 5, 2)->nullable();
            $t->string('estado', 20)->default('Registrado')->index();
            $t->string('sustento')->nullable();
            $t->string('sustento_archivo')->nullable();
            $t->string('sustento_nombre')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['empresa_id', 'periodo']);
        });

        // El perfil de RR. HH. registra sus propios indicadores, como ya hace con dotación y obligaciones.
        $rol = DB::table('roles')->where('clave', 'rrhh')->value('id');
        if ($rol) {
            foreach (['ver', 'crear', 'editar', 'eliminar', 'exportar'] as $a) {
                DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => 'rh-indicadores', 'accion' => $a]);
            }
        }
    }

    public function down(): void
    {
        DB::table('rol_permisos')->where('modulo', 'rh-indicadores')->delete();
        Schema::dropIfExists('rh_indicadores');
    }
};

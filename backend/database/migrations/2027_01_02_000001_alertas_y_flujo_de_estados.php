<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Motor de alertas y planes de acción: responsable, fecha límite, evidencia y validación de Gerencia. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alertas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->nullable()->constrained('empresas')->restrictOnDelete();
            $t->string('tipo', 20)->index();                 // código: OBS (observación de un registro), SC, IB…
            $t->string('titulo', 200);
            $t->text('descripcion')->nullable();
            $t->string('origen_recurso', 40)->nullable();
            $t->unsignedBigInteger('origen_id')->nullable();
            $t->string('clave', 120)->nullable();            // identifica el hecho para no duplicar alertas abiertas
            $t->string('ntv', 40)->nullable()->index();
            $t->decimal('importe', 14, 2)->nullable();
            $t->string('prioridad', 10)->default('Media');
            $t->foreignId('responsable_id')->nullable()->constrained('users')->nullOnDelete();
            $t->date('fecha_limite')->nullable()->index();
            $t->string('estado', 20)->default('Abierta')->index();   // Abierta → Con evidencia → Cerrada
            $t->string('referencia_evidencia')->nullable();
            $t->text('motivo_rechazo')->nullable();
            $t->string('sustento')->nullable();
            $t->string('sustento_nombre')->nullable();
            $t->string('sustento_archivo')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['origen_recurso', 'origen_id']);
        });

        if ($rol = DB::table('roles')->where('clave', 'tesoreria')->value('id')) {
            foreach (['ver', 'crear', 'editar'] as $a) {
                DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => 'alertas', 'accion' => $a]);
            }
        }
    }

    public function down(): void
    {
        DB::table('rol_permisos')->where('modulo', 'alertas')->delete();
        Schema::dropIfExists('alertas');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tesorería T5: partidas que explican la diferencia entre el saldo del extracto y el de libros. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partidas_conciliacion', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('cuenta_id')->constrained('cuentas')->restrictOnDelete();
            $t->date('fecha');
            $t->string('tipo', 60);
            $t->string('concepto');
            $t->decimal('importe', 14, 2);               // siempre positivo; el efecto lo da el tipo
            $t->string('estado_partida', 20)->default('Pendiente')->index();
            $t->date('fecha_conciliada')->nullable();
            $t->string('estado', 20)->default('Registrado')->index();
            $t->string('sustento')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['cuenta_id', 'fecha']);
        });

        if ($rol = DB::table('roles')->where('clave', 'tesoreria')->value('id')) {
            foreach (['ver', 'crear', 'editar', 'eliminar', 'exportar'] as $a) {
                DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => 'partidas-conciliacion', 'accion' => $a]);
            }
        }
    }

    public function down(): void
    {
        DB::table('rol_permisos')->where('modulo', 'partidas-conciliacion')->delete();
        Schema::dropIfExists('partidas_conciliacion');
    }
};

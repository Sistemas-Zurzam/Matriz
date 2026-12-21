<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Presupuestos: ingresos, costos y gastos presupuestados por empresa y periodo, para compararlos con lo ejecutado. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presupuestos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->char('periodo', 7)->index();
            $t->decimal('ingresos_presupuestados', 14, 2);
            $t->decimal('costos_presupuestados', 14, 2)->nullable();
            $t->decimal('gastos_presupuestados', 14, 2)->nullable();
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
    }

    public function down(): void
    {
        DB::table('rol_permisos')->where('modulo', 'presupuestos')->delete();   // por si un perfil lo recibió desde Perfiles y permisos
        Schema::dropIfExists('presupuestos');
    }
};

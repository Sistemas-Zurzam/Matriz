<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Procesos y riesgos: catálogo de procesos por empresa y matriz de riesgos (probabilidad × impacto). */
return new class extends Migration
{
    private function comunes(Blueprint $t): void
    {
        $t->string('estado', 20)->default('Registrado')->index();
        $t->string('sustento')->nullable();
        $t->string('sustento_archivo')->nullable();
        $t->string('sustento_nombre')->nullable();
        $t->text('observaciones')->nullable();
        $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
        $t->timestamps();
    }

    public function up(): void
    {
        Schema::create('procesos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->string('departamento', 120);
            $t->string('proceso', 255);
            $t->string('objetivo', 255)->nullable();
            $t->string('responsable', 120)->nullable();
            $t->string('participantes', 255)->nullable();
            $t->string('entradas', 255)->nullable();
            $t->text('actividades')->nullable();
            $t->string('resultados', 255)->nullable();
            $t->string('documentacion', 255)->nullable();
            $t->string('controles', 255)->nullable();
            $t->string('indicadores', 255)->nullable();
            $t->string('frecuencia', 20)->nullable();
            $t->string('riesgos_asociados', 255)->nullable();
            $t->string('tiempo_esperado', 60)->nullable();
            $t->string('version', 20)->nullable();
            $t->text('deficiencias')->nullable();
            $this->comunes($t);
            $t->unique(['empresa_id', 'proceso']);
        });

        Schema::create('riesgos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->string('riesgo_identificado', 255);
            $t->string('departamento', 120)->nullable();
            $t->string('categoria', 20);
            $t->string('causa', 255)->nullable();
            $t->unsignedTinyInteger('probabilidad_riesgo');
            $t->unsignedTinyInteger('impacto_riesgo');
            $t->string('evidencia', 255)->nullable();
            $t->string('control_existente', 255)->nullable();
            $t->string('accion_correctiva', 255)->nullable();
            $t->string('responsable', 120)->nullable();
            $t->date('fecha_limite')->nullable();
            $t->string('estado_riesgo', 20)->default('Abierto')->index();
            $t->string('validacion_cumplimiento', 20)->default('Pendiente');
            $this->comunes($t);
        });
    }

    public function down(): void
    {
        DB::table('rol_permisos')->whereIn('modulo', ['procesos', 'riesgos'])->delete();
        Schema::dropIfExists('riesgos');
        Schema::dropIfExists('procesos');
    }
};

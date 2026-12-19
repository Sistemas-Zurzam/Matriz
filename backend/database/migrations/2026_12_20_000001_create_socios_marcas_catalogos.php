<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Módulo Empresas: socios (hoja «Socios»), marcas y catálogos de departamentos / centros de costo. */
return new class extends Migration
{
    private function comunes(Blueprint $t): void
    {
        $t->string('estado', 20)->default('Registrado')->index();
        $t->string('sustento')->nullable();
        $t->text('observaciones')->nullable();
        $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
        $t->timestamps();
    }

    public function up(): void
    {
        Schema::create('socios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->string('socio');
            $t->string('tipo_persona', 10)->nullable();
            $t->decimal('participacion_directa', 6, 2)->nullable();
            $t->decimal('participacion_indirecta', 6, 2)->nullable();
            $t->string('grupo')->nullable();
            $t->string('cargo')->nullable();
            $t->date('fecha_vigencia')->nullable();
            $t->decimal('aportes', 14, 2)->nullable();
            $this->comunes($t);
            $t->unique(['empresa_id', 'socio', 'fecha_vigencia']);
        });

        Schema::create('marcas', function (Blueprint $t) {
            $t->id();
            $t->string('nombre')->unique();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $this->comunes($t);
        });

        Schema::create('catalogos', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 20);                 // departamento | centro_costo
            $t->string('nombre');
            $this->comunes($t);
            $t->unique(['tipo', 'nombre']);
        });
    }

    public function down(): void
    {
        foreach (['catalogos', 'marcas', 'socios'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};

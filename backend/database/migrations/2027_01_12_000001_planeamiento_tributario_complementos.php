<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Planeamiento tributario: oportunidades de ahorro, reglas tributarias que valida el Contador y recomendaciones. */
return new class extends Migration
{
    private const MODULOS = ['oportunidades-tributarias', 'reglas-tributarias', 'recomendaciones-tributarias'];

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
        Schema::create('oportunidades_tributarias', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->string('situacion', 255);
            $t->text('alternativa')->nullable();
            $t->string('sustento_normativo', 255)->nullable();
            $t->string('requisitos', 255)->nullable();
            $t->decimal('ahorro_estimado', 14, 2)->nullable();
            $t->string('riesgo', 20)->default('Por evaluar');
            $t->string('responsable', 120)->nullable();
            $t->date('fecha_implementacion')->nullable();
            $t->string('validacion_contador', 20)->default('Pendiente');
            $t->string('aprobacion_gerencial', 20)->default('Pendiente');
            $this->comunes($t);
        });

        Schema::create('reglas_tributarias', function (Blueprint $t) {
            $t->id();
            $t->string('nombre', 120);
            $t->string('aplica_a', 30);                       // IGV · Pago a cuenta · Renta anual
            $t->decimal('tasa', 7, 4)->nullable();            // porcentaje, p. ej. 18.0000
            $t->string('base', 255)->nullable();
            $t->string('sustento_normativo', 255)->nullable();
            $t->date('vigente_desde')->nullable();
            $t->date('vigente_hasta')->nullable();
            $t->string('validacion_contador', 20)->default('Pendiente');
            $this->comunes($t);
        });

        Schema::create('recomendaciones_tributarias', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->nullable()->constrained('empresas')->restrictOnDelete();
            $t->string('titulo', 255);
            $t->text('detalle')->nullable();
            $t->string('prioridad', 20)->default('Media');
            $t->string('estado_recomendacion', 20)->default('Pendiente');
            $t->date('fecha_limite')->nullable();
            $this->comunes($t);
        });

        if ($rol = DB::table('roles')->where('clave', 'contabilidad')->value('id')) {
            foreach (self::MODULOS as $m) {
                foreach (['ver', 'crear', 'editar', 'eliminar', 'exportar'] as $a) {
                    DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => $m, 'accion' => $a]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('rol_permisos')->whereIn('modulo', self::MODULOS)->delete();
        Schema::dropIfExists('recomendaciones_tributarias');
        Schema::dropIfExists('reglas_tributarias');
        Schema::dropIfExists('oportunidades_tributarias');
    }
};

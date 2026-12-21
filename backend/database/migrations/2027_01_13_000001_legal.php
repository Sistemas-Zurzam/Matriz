<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Legal y contingencias: expedientes legales y checklist de cumplimiento por empresa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expedientes_legales', function (Blueprint $t) {
            $t->id();
            $t->string('codigo_expediente', 40)->unique();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->string('tipo_caso', 60);
            $t->date('fecha')->nullable();
            $t->string('estado_expediente', 20)->default('Abierto')->index();
            $t->string('responsable', 120)->nullable();
            $t->string('abogado', 120)->nullable();
            $t->date('plazo')->nullable()->index();
            $t->string('actuacion', 255)->nullable();
            $t->string('estrategia', 255)->nullable();
            $t->string('probabilidad', 20)->default('Por evaluar');
            $t->decimal('impacto', 14, 2)->nullable();
            $t->decimal('provision_contable', 14, 2)->nullable();
            $t->string('medidas', 255)->nullable();
            $t->string('resultado', 255)->nullable();
            $t->string('estado', 20)->default('Registrado')->index();
            $t->string('sustento')->nullable();
            $t->string('sustento_archivo')->nullable();
            $t->string('sustento_nombre')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('checklist_legal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $t->string('requisito', 120);
            $t->string('respuesta', 20);
            $t->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['empresa_id', 'requisito']);
        });

        $ahora = now();
        $rol = DB::table('roles')->where('clave', 'legal')->value('id') ?? DB::table('roles')->insertGetId([
            'clave' => 'legal', 'nombre' => 'Legal', 'descripcion' => 'Expedientes y contingencias legales y checklist de cumplimiento.', 'sistema' => false, 'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
        foreach (['legal' => ['ver', 'crear', 'editar', 'eliminar', 'exportar'], 'empresas' => ['ver', 'exportar'], 'catalogos' => ['ver']] as $modulo => $acciones) {
            foreach ($acciones as $a) {
                DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => $modulo, 'accion' => $a]);
            }
        }
    }

    public function down(): void
    {
        if ($rol = DB::table('roles')->where('clave', 'legal')->value('id')) {
            DB::table('rol_permisos')->where('rol_id', $rol)->delete();
            DB::table('roles')->where('id', $rol)->delete();
        }
        Schema::dropIfExists('checklist_legal');
        Schema::dropIfExists('expedientes_legales');
    }
};

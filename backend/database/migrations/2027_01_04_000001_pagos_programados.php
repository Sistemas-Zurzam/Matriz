<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Programación de pagos: Tesorería propone, otra persona aprueba y los montos altos exigen una segunda aprobación distinta. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagos_programados', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('cobro_pago_id')->nullable()->constrained('cobros_pagos')->nullOnDelete();
            $t->string('beneficiario');
            $t->string('concepto');
            $t->decimal('importe', 14, 2);
            $t->char('moneda', 3)->default('PEN');
            $t->date('fecha_programada')->index();
            $t->string('estado', 24)->default('Propuesto')->index();   // Propuesto · Primera aprobación · Autorizado · Pagado · Rechazado
            $t->foreignId('aprobado_1_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('aprobado_1_en')->nullable();
            $t->foreignId('aprobado_2_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('aprobado_2_en')->nullable();
            $t->text('motivo_rechazo')->nullable();
            $t->date('pagado_en')->nullable();
            $t->string('referencia_pago', 120)->nullable();
            $t->string('sustento')->nullable();
            $t->string('sustento_archivo')->nullable();
            $t->string('sustento_nombre')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        if ($rol = DB::table('roles')->where('clave', 'tesoreria')->value('id')) {
            foreach (['ver', 'crear', 'editar', 'eliminar'] as $a) {
                DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => 'pagos-programados', 'accion' => $a]);
            }
        }
    }

    public function down(): void
    {
        DB::table('rol_permisos')->where('modulo', 'pagos-programados')->delete();
        Schema::dropIfExists('pagos_programados');
    }
};

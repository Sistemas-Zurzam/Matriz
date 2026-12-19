<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Campos de la ficha completa de la razón social (prototipo): condición, sedes, servicios, costos de estructura, licencias, contratos. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', function (Blueprint $t) {
            $t->string('condicion_tributaria', 20)->nullable()->after('estado_ruc');
            $t->string('gerente')->nullable()->after('representante_legal');
            $t->string('sedes')->nullable()->after('domicilio_fiscal');
            $t->string('servicios_presta', 1000)->nullable()->after('clientes');
            $t->string('servicios_recibe', 1000)->nullable()->after('servicios_presta');
            $t->decimal('costo_tributario_mensual', 14, 2)->nullable()->after('costo_adm_mensual');
            $t->decimal('costo_laboral_mensual', 14, 2)->nullable()->after('costo_tributario_mensual');
            $t->string('licencias_permisos', 1000)->nullable()->after('costo_laboral_mensual');
            $t->string('contratos_empresariales', 1000)->nullable()->after('licencias_permisos');
            $t->string('estado_operativo', 30)->nullable()->after('contratos_empresariales');
            $t->date('fecha_ultima_revision')->nullable()->after('estado_operativo');
        });
    }

    public function down(): void
    {
        Schema::table('empresas', function (Blueprint $t) {
            $t->dropColumn(['condicion_tributaria', 'gerente', 'sedes', 'servicios_presta', 'servicios_recibe', 'costo_tributario_mensual',
                'costo_laboral_mensual', 'licencias_permisos', 'contratos_empresariales', 'estado_operativo', 'fecha_ultima_revision']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tablas tomadas de las pestañas de «Zurzam Matriz Maestra 2027».
 * Importes en decimal(14,2). Periodo en formato AAAA-MM.
 * Todos los registros llevan estado (Registrado → Validado), sustento y observaciones.
 */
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

    private function empresa(Blueprint $t): void
    {
        $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
    }

    public function up(): void
    {
        Schema::create('empresas', function (Blueprint $t) {
            $t->id();
            $t->char('ruc', 11)->unique();
            $t->string('razon_social');
            $t->string('nombre_comercial')->nullable();
            $t->string('marcas')->nullable();
            $t->string('actividad')->nullable();
            $t->string('estado_ruc', 30)->nullable();
            $t->date('fecha_constitucion')->nullable();
            $t->decimal('capital_social', 14, 2)->nullable();
            $t->string('regimen_tributario', 40)->nullable();
            $t->string('regimen_laboral', 40)->nullable();
            $t->string('representante_legal')->nullable();
            $t->string('domicilio_fiscal')->nullable();
            $t->string('clientes', 20)->nullable();
            $t->decimal('costo_adm_mensual', 14, 2)->nullable();
            $this->comunes($t);
        });

        Schema::create('bancos', function (Blueprint $t) {
            $t->id();
            $this->empresa($t);
            $t->date('fecha_corte')->index();
            $t->string('banco');
            $t->string('ultimos4', 4)->nullable();
            $t->char('moneda', 3)->default('PEN');
            $t->decimal('tipo_cambio', 8, 4)->nullable();
            $t->decimal('saldo_extracto', 14, 2)->nullable();
            $t->decimal('saldo_libros', 14, 2)->nullable();
            $t->decimal('fondos_restringidos', 14, 2)->nullable();
            $this->comunes($t);
        });

        Schema::create('deudas', function (Blueprint $t) {
            $t->id();
            $this->empresa($t);
            $t->string('acreedor');
            $t->string('tipo', 40)->nullable();
            $t->char('moneda', 3)->default('PEN');
            $t->date('fecha_corte')->nullable();
            $t->decimal('monto_original', 14, 2)->nullable();
            $t->decimal('capital_pendiente', 14, 2);
            $t->decimal('cuota', 14, 2)->nullable();
            $t->decimal('tasa', 8, 4)->nullable();
            $t->date('proximo_vencimiento')->nullable();
            $t->unsignedSmallInteger('cuotas_pendientes')->nullable();
            $t->string('garantia')->nullable();
            $t->string('estado_deuda', 20)->nullable();
            $this->comunes($t);
        });

        Schema::create('cobros_pagos', function (Blueprint $t) {
            $t->id();
            $this->empresa($t);
            $t->string('tipo', 10);                       // Cobrar | Pagar
            $t->string('contraparte');
            $t->string('ruc_contraparte', 11)->nullable();
            $t->boolean('vinculada')->default(false);
            $t->string('documento');
            $t->date('fecha_emision')->nullable();
            $t->date('fecha_vencimiento')->nullable();
            $t->date('fecha_corte')->nullable();
            $t->decimal('saldo', 14, 2);
            $t->string('estado_pago', 20)->nullable();
            $this->comunes($t);
            $t->unique(['empresa_id', 'tipo', 'documento']);
        });

        Schema::create('flujos', function (Blueprint $t) {
            $t->id();
            $this->empresa($t);
            $t->char('periodo', 7)->index();
            $t->string('tipo_corte', 20)->nullable();
            $t->string('marca')->nullable();
            $t->string('entrada_salida', 10);             // Entrada | Salida
            $t->string('categoria', 40);
            $t->string('detalle')->nullable();
            $t->boolean('vinculada')->default(false);
            $t->decimal('importe', 14, 2);
            $t->date('fecha_corte')->nullable();
            $this->comunes($t);
        });

        Schema::create('transferencias_internas', function (Blueprint $t) {
            $t->id();
            $t->string('referencia')->unique();
            $t->date('fecha')->index();
            $t->foreignId('empresa_origen_id')->nullable()->constrained('empresas')->nullOnDelete();
            $t->string('origen')->nullable();
            $t->foreignId('empresa_destino_id')->nullable()->constrained('empresas')->nullOnDelete();
            $t->string('destino')->nullable();
            $t->string('tipo', 40);
            $t->string('concepto')->nullable();
            $t->decimal('importe', 14, 2);
            $t->string('documento')->nullable();
            $t->decimal('saldo_pendiente', 14, 2)->nullable();
            $this->comunes($t);
        });

        Schema::create('dotacion', function (Blueprint $t) {
            $t->id();
            $this->empresa($t);
            $t->char('periodo', 7)->index();
            $t->string('tipo_corte', 20)->nullable();
            $t->string('area');
            $t->string('marca')->nullable();
            $t->string('modalidad', 20);
            $t->unsignedInteger('personas');
            $t->decimal('remuneracion', 14, 2)->nullable();
            $t->decimal('aportes', 14, 2)->nullable();
            $t->decimal('provision', 14, 2)->nullable();
            $t->decimal('otros', 14, 2)->nullable();
            $t->string('jornada')->nullable();
            $this->comunes($t);
        });

        Schema::create('rh_obligaciones', function (Blueprint $t) {
            $t->id();
            $this->empresa($t);
            $t->date('fecha_corte')->nullable();
            $t->string('categoria', 40);
            $t->string('caso');
            $t->text('descripcion')->nullable();
            $t->unsignedInteger('personas')->nullable();
            $t->decimal('monto', 14, 2)->nullable();
            $t->string('base_importe', 20)->nullable();   // Confirmado | Estimado | Por determinar
            $t->date('vencimiento')->nullable();
            $t->string('prioridad', 10)->nullable();
            $t->string('estado_caso', 20)->nullable();
            $t->string('accion')->nullable();
            $this->comunes($t);
        });
    }

    public function down(): void
    {
        foreach (['rh_obligaciones', 'dotacion', 'transferencias_internas', 'flujos', 'cobros_pagos', 'deudas', 'bancos', 'empresas'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};

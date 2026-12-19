<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cronograma de cuotas de cada préstamo, con el pago de cada cuota. El préstamo se actualiza solo a partir de él. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cuotas_deuda', function (Blueprint $t) {
            $t->id();
            $t->foreignId('deuda_id')->constrained('deudas')->cascadeOnDelete();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->unsignedSmallInteger('numero');
            $t->date('fecha_vencimiento')->index();
            $t->decimal('capital', 14, 2);
            $t->decimal('interes', 14, 2)->default(0);
            $t->decimal('otros', 14, 2)->default(0);          // seguros, comisiones, portes
            $t->string('estado', 12)->default('Pendiente');   // Pendiente · Parcial · Pagada
            $t->date('fecha_pago')->nullable();
            $t->decimal('monto_pagado', 14, 2)->default(0);
            $t->string('referencia_pago', 120)->nullable();
            $t->foreignId('pagado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['deuda_id', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cuotas_deuda');
    }
};

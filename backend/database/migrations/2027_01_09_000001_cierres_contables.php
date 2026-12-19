<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cierre contable mensual por empresa. El historial de cierres y reaperturas queda además en la bitácora. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cierres_contables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->string('periodo', 7);
            $t->boolean('cerrado')->default(true);
            $t->foreignId('cerrado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('cerrado_en')->nullable();
            $t->foreignId('reabierto_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reabierto_en')->nullable();
            $t->string('motivo_reapertura', 500)->nullable();
            $t->unsignedSmallInteger('reaperturas')->default(0);
            $t->timestamps();
            $t->unique(['empresa_id', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cierres_contables');
    }
};

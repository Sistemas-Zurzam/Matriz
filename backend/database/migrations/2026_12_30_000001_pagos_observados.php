<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tesorería T4: seguimiento del sustento de los pagos (egresos del extracto) y ajustes configurables de Tesorería.
 * Estado del sustento: Pendiente → Sustentado (lo registra Tesorería) → Conforme (lo confirma otra persona).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('movimientos_bancarios', function (Blueprint $t) {
            $t->string('sustento_archivo')->nullable();
            $t->string('sustento_nombre')->nullable();
            $t->string('sustento_estado', 20)->default('Pendiente')->index();
            $t->text('observacion_pago')->nullable();
            $t->foreignId('sustentado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('sustentado_en')->nullable();
            $t->foreignId('conforme_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('conforme_en')->nullable();
        });

        Schema::create('ajustes_tesoreria', function (Blueprint $t) {
            $t->string('clave', 60)->primary();
            $t->text('valor');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ajustes_tesoreria');
        Schema::table('movimientos_bancarios', function (Blueprint $t) {
            $t->dropIndex(['sustento_estado']);
            $t->dropConstrainedForeignId('sustentado_por');
            $t->dropConstrainedForeignId('conforme_por');
            $t->dropColumn(['sustento_archivo', 'sustento_nombre', 'sustento_estado', 'observacion_pago', 'sustentado_en', 'conforme_en']);
        });
    }
};

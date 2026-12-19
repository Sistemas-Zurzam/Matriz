<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Algunas tablas de registros no tenían las columnas del archivo de sustento: al adjuntar un archivo el guardado fallaba. */
return new class extends Migration
{
    private const TABLAS = ['cuentas', 'saldos_diarios', 'ntv_lineas', 'partidas_conciliacion', 'personas', 'reglas_categoria'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::hasTable($tabla) && ! Schema::hasColumn($tabla, 'sustento_archivo') && Schema::table($tabla, function (Blueprint $t) {
                $t->string('sustento_archivo')->nullable();
                $t->string('sustento_nombre')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::hasColumn($tabla, 'sustento_archivo') && Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn(['sustento_archivo', 'sustento_nombre']));
        }
    }
};

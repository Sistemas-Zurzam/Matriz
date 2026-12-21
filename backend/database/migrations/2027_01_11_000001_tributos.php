<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Planeamiento tributario: obligaciones y declaraciones por empresa, tributo y periodo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tributos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->char('periodo', 7)->index();
            $t->string('tipo_corte', 20)->nullable();
            $t->string('tributo', 40);                       // IGV · Renta — pago a cuenta · Renta — regularización anual · Retenciones · Detracciones · ITAN · Otros
            $t->string('estado_declaracion', 20)->default('Pendiente');   // Pendiente · Presentada · Rectificada
            $t->decimal('base_imponible', 14, 2)->nullable();
            $t->decimal('determinado', 14, 2);
            $t->decimal('credito_fiscal', 14, 2)->nullable();
            $t->decimal('pagado', 14, 2)->default(0);
            $t->decimal('multas_intereses', 14, 2)->nullable();
            $t->boolean('fraccionamiento')->default(false);
            $t->date('fecha_vencimiento')->nullable()->index();
            $t->date('fecha_presentacion')->nullable();
            $t->string('estado', 20)->default('Registrado')->index();
            $t->string('sustento')->nullable();
            $t->string('sustento_archivo')->nullable();
            $t->string('sustento_nombre')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        if ($rol = DB::table('roles')->where('clave', 'contabilidad')->value('id')) {
            foreach (['ver', 'crear', 'editar', 'eliminar', 'exportar'] as $a) {
                DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => 'tributos', 'accion' => $a]);
            }
        }
    }

    public function down(): void
    {
        DB::table('rol_permisos')->where('modulo', 'tributos')->delete();
        Schema::dropIfExists('tributos');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Operaciones vinculadas: servicios y operaciones entre empresas del grupo, y la cotización externa con la que se comparan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operaciones_vinculadas', function (Blueprint $t) {
            $t->id();
            $t->char('periodo', 7)->index();
            $t->date('fecha_documento')->nullable();
            $t->foreignId('empresa_origen_id')->constrained('empresas')->restrictOnDelete();      // prestadora
            $t->foreignId('empresa_destino_id')->constrained('empresas')->restrictOnDelete();     // receptora
            $t->string('tipo', 30);
            $t->string('servicio', 255);
            $t->string('comprobante', 60)->nullable();
            $t->string('contrato', 255)->nullable();
            $t->decimal('costo_real', 14, 2)->nullable();
            $t->decimal('base_imponible', 14, 2);
            $t->decimal('igv', 14, 2)->nullable();
            $t->string('sustento_servicio', 255)->nullable();
            $t->string('criterio_precio', 255)->nullable();
            $t->string('referencia', 255)->nullable();
            $t->string('estado_pago', 20)->default('Pendiente');
            $t->decimal('importe_registrado_receptora', 14, 2)->nullable();
            $t->string('estado', 20)->default('Registrado')->index();
            $t->string('sustento')->nullable();
            $t->string('sustento_archivo')->nullable();
            $t->string('sustento_nombre')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('cotizaciones_vinculadas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_origen_id')->constrained('empresas')->cascadeOnDelete();
            $t->foreignId('empresa_destino_id')->constrained('empresas')->cascadeOnDelete();
            $t->string('servicio', 255);
            $t->decimal('monto', 14, 2);
            $t->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['empresa_origen_id', 'empresa_destino_id', 'servicio'], 'cotizacion_unica');
        });

        if ($rol = DB::table('roles')->where('clave', 'contabilidad')->value('id')) {
            foreach (['ver', 'crear', 'editar', 'eliminar', 'exportar'] as $a) {
                DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => 'operaciones-vinculadas', 'accion' => $a]);
            }
        }
    }

    public function down(): void
    {
        DB::table('rol_permisos')->where('modulo', 'operaciones-vinculadas')->delete();
        Schema::dropIfExists('cotizaciones_vinculadas');
        Schema::dropIfExists('operaciones_vinculadas');
    }
};

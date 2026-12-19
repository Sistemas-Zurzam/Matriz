<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Conciliación de notas de venta (NTV): líneas de los 4 reportes de origen y área responsable de cada alerta. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ntv_lineas', function (Blueprint $t) {
            $t->id();
            $t->string('fuente', 12)->index();                 // ntv | entregas | pasarela | comprob
            $t->foreignId('empresa_id')->nullable()->constrained('empresas')->restrictOnDelete();   // solo en el reporte comercial (empresa vendedora)
            $t->string('ntv', 40)->index();
            $t->date('fecha')->nullable();
            $t->decimal('importe', 14, 2)->nullable();         // total · cobrado · bruto · total del comprobante
            $t->decimal('importe_aux', 14, 2)->nullable();     // costo de productos · devoluciones · neto
            $t->decimal('importe_sep', 14, 2)->nullable();     // separación · costo de distribución · comisión
            $t->decimal('compensacion', 14, 2)->nullable();
            $t->string('estado_fuente', 30)->nullable();       // Vigente/Anulada · estado logístico
            $t->string('tipo', 30)->nullable();                // tipo de comprobante
            $t->string('medio', 40)->nullable();
            $t->string('cuenta', 100)->nullable();
            $t->string('operacion', 60)->nullable()->index();
            $t->string('documento', 60)->nullable();
            $t->date('fecha_aux')->nullable();                 // fecha de separación · fecha de abono
            $t->json('datos')->nullable();
            $t->char('huella', 40)->unique();
            $t->string('estado', 20)->default('Registrado');
            $t->string('sustento')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::table('alertas', fn (Blueprint $t) => $t->string('area', 30)->nullable()->after('tipo'));

        if ($rol = DB::table('roles')->where('clave', 'tesoreria')->value('id')) {
            foreach (['ver', 'crear', 'exportar'] as $a) {
                DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => 'ntv-lineas', 'accion' => $a]);
            }
        }
    }

    public function down(): void
    {
        DB::table('rol_permisos')->where('modulo', 'ntv-lineas')->delete();
        Schema::table('alertas', fn (Blueprint $t) => $t->dropColumn('area'));
        Schema::dropIfExists('ntv_lineas');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contabilidad, etapa C1: registro de resultados (hoja C_Resultados) y de balance (hoja C_Balance) de la Matriz Maestra.
 * También crea el perfil «Contabilidad», que solo ve y registra lo contable.
 */
return new class extends Migration
{
    private function comunes(Blueprint $t): void
    {
        $t->string('estado', 20)->default('Registrado')->index();
        $t->string('sustento')->nullable();
        $t->string('sustento_archivo')->nullable();
        $t->string('sustento_nombre')->nullable();
        $t->text('observaciones')->nullable();
        $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
        $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
        $t->timestamps();
    }

    public function up(): void
    {
        Schema::create('contab_resultados', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->char('periodo', 7)->index();
            $t->string('tipo_corte', 20)->nullable();
            $t->foreignId('marca_id')->nullable()->constrained('marcas')->restrictOnDelete();
            $t->foreignId('centro_costo_id')->nullable()->constrained('catalogos')->restrictOnDelete();
            $t->string('cuenta_contable', 20);
            $t->string('concepto_contable');
            $t->string('clasificacion', 30);          // Ingreso · Costo directo · Gasto operativo · Gasto financiero · Otros ingresos · Otros gastos · Impuesto a la renta
            $t->string('fijo_variable', 12)->nullable();
            $t->boolean('vinculada')->default(false);
            $t->decimal('importe_sin_igv', 14, 2);
            $this->comunes($t);
        });

        Schema::create('contab_balances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->date('fecha_corte')->index();
            $t->string('cuenta_contable', 20);
            $t->string('concepto_contable');
            $t->string('grupo_contable', 12);          // Activo · Pasivo · Patrimonio
            $t->string('naturaleza', 10)->nullable();  // Deudor · Acreedor
            $t->boolean('vinculada')->default(false);
            $t->string('contraparte')->nullable();
            $t->decimal('importe_saldo', 14, 2);
            $this->comunes($t);
        });

        $ahora = now();
        $rol = DB::table('roles')->where('clave', 'contabilidad')->value('id') ?? DB::table('roles')->insertGetId([
            'clave' => 'contabilidad', 'nombre' => 'Contabilidad', 'descripcion' => 'Registro de resultados y balance. No ve Tesorería ni otras áreas.', 'sistema' => false, 'created_at' => $ahora, 'updated_at' => $ahora,
        ]);
        $permisos = ['contab-resultados' => ['ver', 'crear', 'editar', 'eliminar', 'exportar'], 'contab-balances' => ['ver', 'crear', 'editar', 'eliminar', 'exportar'],
            'empresas' => ['ver', 'exportar'], 'catalogos' => ['ver', 'crear', 'editar', 'eliminar']];
        foreach ($permisos as $modulo => $acciones) {
            foreach ($acciones as $a) {
                DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => $modulo, 'accion' => $a]);
            }
        }
    }

    public function down(): void
    {
        $rol = DB::table('roles')->where('clave', 'contabilidad')->value('id');
        $rol && DB::table('rol_permisos')->where('rol_id', $rol)->delete();
        DB::table('roles')->where('clave', 'contabilidad')->delete();
        Schema::dropIfExists('contab_balances');
        Schema::dropIfExists('contab_resultados');
    }
};

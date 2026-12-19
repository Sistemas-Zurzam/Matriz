<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tesorería T3: movimientos del extracto bancario y reglas para clasificarlos por concepto. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('movimientos_bancarios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('cuenta_id')->constrained('cuentas')->restrictOnDelete();
            $t->date('fecha');
            $t->string('nro_documento', 60)->nullable();
            $t->string('codigo', 30)->nullable();
            $t->string('concepto');
            $t->decimal('importe', 14, 2);               // + ingreso, − egreso
            $t->string('categoria', 80)->nullable();     // null = sin categoría
            $t->string('beneficiario')->nullable();
            $t->string('estado', 20)->default('Registrado')->index();
            $t->string('sustento')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['cuenta_id', 'fecha']);
            $t->index(['cuenta_id', 'nro_documento']);
        });

        Schema::create('reglas_categoria', function (Blueprint $t) {
            $t->id();
            $t->string('texto', 120);                    // fragmento del concepto del banco
            $t->string('categoria', 80);
            $t->smallInteger('prioridad')->default(0);
            $t->boolean('activa')->default(true);
            $t->string('estado', 20)->default('Registrado');
            $t->string('sustento')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique('texto');
        });

        if ($rol = DB::table('roles')->where('clave', 'tesoreria')->value('id')) {
            foreach (['ver', 'crear', 'editar', 'eliminar', 'exportar'] as $a) {
                DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => 'movimientos-bancarios', 'accion' => $a]);
            }
        }
    }

    public function down(): void
    {
        DB::table('rol_permisos')->where('modulo', 'movimientos-bancarios')->delete();
        Schema::dropIfExists('reglas_categoria');
        Schema::dropIfExists('movimientos_bancarios');
    }
};

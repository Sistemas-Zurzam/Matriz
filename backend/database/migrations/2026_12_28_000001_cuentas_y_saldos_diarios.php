<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tesorería T1: cuentas (bancos, cajas, pasarelas, páginas web) y su saldo al cierre de cada día.
 * Las cuentas se crean a partir de los registros de «bancos» existentes (el saldo del extracto, nunca el de libros).
 * Un saldo faltante queda sin registrar: no se asume cero.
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

    public static function tipoPorNombre(string $nombre): string
    {
        $n = mb_strtolower($nombre);

        return match (true) {
            str_contains($n, 'caja') || str_contains($n, 'efectivo') => 'Efectivo',
            (bool) preg_match('/pasarela|ligo|yape|plin|billetera|niubiz|izipay/', $n) => 'Pasarela',
            (bool) preg_match('/web|página|pagina/', $n) => 'Página web',
            default => 'Banco',
        };
    }

    public function up(): void
    {
        Schema::create('cuentas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->string('nombre', 100);
            $t->string('entidad', 100)->nullable();
            $t->string('ultimos4', 4)->nullable();
            $t->char('moneda', 3)->default('PEN');
            $t->string('tipo_saldo', 20)->default('Banco');
            $t->boolean('activa')->default(true);
            $this->comunes($t);
            $t->unique(['empresa_id', 'nombre']);
        });

        Schema::create('saldos_diarios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $t->foreignId('cuenta_id')->constrained('cuentas')->restrictOnDelete();
            $t->date('fecha')->index();
            $t->decimal('saldo_cierre', 14, 2);
            $this->comunes($t);
            $t->unique(['cuenta_id', 'fecha']);
        });

        // Cuentas y saldos a partir de «bancos».
        $ahora = now();
        $ids = [];
        foreach (DB::table('bancos')->orderBy('fecha_corte')->get() as $b) {
            $nombre = trim($b->banco.($b->ultimos4 ? " ····{$b->ultimos4}" : '')).($b->moneda === 'USD' ? ' (USD)' : '');
            $clave = $b->empresa_id.'|'.$nombre;
            $ids[$clave] ??= DB::table('cuentas')->insertGetId([
                'empresa_id' => $b->empresa_id, 'nombre' => mb_substr($nombre, 0, 100), 'entidad' => $b->banco, 'ultimos4' => $b->ultimos4,
                'moneda' => $b->moneda ?: 'PEN', 'tipo_saldo' => self::tipoPorNombre($b->banco), 'activa' => true,
                'estado' => 'Validado', 'creado_por' => $b->creado_por, 'validado_por' => $b->validado_por, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
            if ($b->saldo_extracto === null) {
                continue;
            }
            DB::table('saldos_diarios')->updateOrInsert(['cuenta_id' => $ids[$clave], 'fecha' => substr($b->fecha_corte, 0, 10)], [
                'empresa_id' => $b->empresa_id, 'saldo_cierre' => $b->saldo_extracto, 'estado' => $b->estado, 'sustento' => $b->sustento,
                'creado_por' => $b->creado_por, 'validado_por' => $b->validado_por, 'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }

        // Tesorería puede operar las cuentas y el cierre diario.
        if ($rol = DB::table('roles')->where('clave', 'tesoreria')->value('id')) {
            foreach (['cuentas', 'saldos-diarios'] as $modulo) {
                foreach (['ver', 'crear', 'editar', 'eliminar', 'exportar'] as $a) {
                    DB::table('rol_permisos')->insertOrIgnore(['rol_id' => $rol, 'modulo' => $modulo, 'accion' => $a]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('rol_permisos')->whereIn('modulo', ['cuentas', 'saldos-diarios'])->delete();
        Schema::dropIfExists('saldos_diarios');
        Schema::dropIfExists('cuentas');
    }
};

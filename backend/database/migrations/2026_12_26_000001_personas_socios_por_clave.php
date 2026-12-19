<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Las personas dejan de escribirse como texto en cada fila de socios: existe una tabla `personas`
 * y el socio apunta a ella (`persona_id`) o, si es otra empresa del grupo, a `socio_empresa_id`.
 * Así una persona que es socia de tres empresas es UNA fila, con un solo nombre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personas', function (Blueprint $t) {
            $t->id();
            $t->string('nombre');
            $t->string('tipo_persona', 10)->nullable();            // Natural | Jurídica
            $t->string('documento_identidad', 20)->nullable()->unique();   // DNI, CE o RUC
            $t->string('estado', 20)->default('Registrado')->index();
            $t->string('sustento')->nullable();
            $t->text('observaciones')->nullable();
            $t->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('validado_por')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['nombre', 'tipo_persona']);
        });

        Schema::table('socios', fn (Blueprint $t) => $t->foreignId('persona_id')->nullable()->after('empresa_id')->constrained('personas')->restrictOnDelete());

        $cache = [];
        foreach (DB::table('socios')->whereNull('socio_empresa_id')->get(['id', 'socio', 'tipo_persona', 'creado_por']) as $s) {
            $clave = mb_strtolower(trim($s->socio)).'|'.($s->tipo_persona ?? '');
            $cache[$clave] ??= DB::table('personas')->insertGetId([
                'nombre' => trim($s->socio), 'tipo_persona' => $s->tipo_persona, 'estado' => 'Registrado', 'creado_por' => $s->creado_por, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('socios')->where('id', $s->id)->update(['persona_id' => $cache[$clave]]);
        }

        // El índice nuevo se crea antes de quitar el viejo: MySQL necesita uno que cubra la clave foránea de empresa_id.
        Schema::table('socios', function (Blueprint $t) {
            $t->unique(['empresa_id', 'persona_id', 'fecha_vigencia'], 'socios_persona_vigencia_unique');
            $t->unique(['empresa_id', 'socio_empresa_id', 'fecha_vigencia'], 'socios_empresa_socia_vigencia_unique');
        });
        Schema::table('socios', fn (Blueprint $t) => $t->dropUnique(['empresa_id', 'socio', 'fecha_vigencia']));
        Schema::table('socios', fn (Blueprint $t) => $t->dropColumn(['socio', 'tipo_persona']));
    }

    public function down(): void
    {
        Schema::table('socios', function (Blueprint $t) {
            $t->string('socio')->nullable()->after('empresa_id');
            $t->string('tipo_persona', 10)->nullable()->after('socio');
        });
        foreach (DB::table('socios')->get(['id', 'persona_id', 'socio_empresa_id']) as $s) {
            $p = $s->persona_id ? DB::table('personas')->where('id', $s->persona_id)->first(['nombre', 'tipo_persona']) : null;
            $e = $s->socio_empresa_id ? DB::table('empresas')->where('id', $s->socio_empresa_id)->value('razon_social') : null;
            DB::table('socios')->where('id', $s->id)->update(['socio' => $e ?? $p?->nombre ?? 'Sin nombre', 'tipo_persona' => $e ? 'Jurídica' : $p?->tipo_persona]);
        }
        Schema::table('socios', function (Blueprint $t) {
            $t->string('socio')->nullable(false)->change();
            $t->unique(['empresa_id', 'socio', 'fecha_vigencia']);
        });
        Schema::table('socios', function (Blueprint $t) {
            $t->dropUnique('socios_persona_vigencia_unique');
            $t->dropUnique('socios_empresa_socia_vigencia_unique');
        });
        Schema::table('socios', fn (Blueprint $t) => $t->dropConstrainedForeignId('persona_id'));
        Schema::dropIfExists('personas');
    }
};

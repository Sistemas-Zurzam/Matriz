<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Las marcas dejan de guardarse como texto en la empresa: viven solo en la tabla `marcas`. */
return new class extends Migration
{
    public function up(): void
    {
        $existentes = DB::table('marcas')->pluck('nombre')->map(fn ($n) => mb_strtolower($n))->flip()->all();
        foreach (DB::table('empresas')->whereNotNull('marcas')->get(['id', 'marcas']) as $e) {
            foreach (explode(',', $e->marcas) as $nombre) {
                $nombre = trim($nombre);
                if ($nombre === '' || isset($existentes[mb_strtolower($nombre)])) {
                    continue;
                }
                $existentes[mb_strtolower($nombre)] = true;
                DB::table('marcas')->insert(['nombre' => $nombre, 'empresa_id' => $e->id, 'estado' => 'Registrado', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn('marcas'));
    }

    public function down(): void
    {
        Schema::table('empresas', fn (Blueprint $t) => $t->string('marcas')->nullable());
        foreach (DB::table('marcas')->orderBy('id')->get(['nombre', 'empresa_id'])->groupBy('empresa_id') as $empresaId => $filas) {
            DB::table('empresas')->where('id', $empresaId)->update(['marcas' => mb_substr($filas->pluck('nombre')->implode(', '), 0, 255)]);
        }
    }
};

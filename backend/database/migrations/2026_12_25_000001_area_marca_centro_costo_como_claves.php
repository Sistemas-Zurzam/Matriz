<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Área, marca y centro de costo dejan de ser texto libre: son claves hacia `catalogos` (departamento / centro_costo)
 * y `marcas`. Lo que ya estaba escrito se enlaza por nombre; lo que no existía se crea en el catálogo.
 *   flujos.marca (texto)    → flujos.marca_id | flujos.centro_costo_id
 *   dotacion.area (texto)   → dotacion.area_id
 *   dotacion.marca (texto)  → dotacion.marca_id
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flujos', function (Blueprint $t) {
            $t->foreignId('marca_id')->nullable()->after('tipo_corte')->constrained('marcas')->restrictOnDelete();
            $t->foreignId('centro_costo_id')->nullable()->after('marca_id')->constrained('catalogos')->restrictOnDelete();
        });
        Schema::table('dotacion', function (Blueprint $t) {
            $t->foreignId('area_id')->nullable()->after('tipo_corte')->constrained('catalogos')->restrictOnDelete();
            $t->foreignId('marca_id')->nullable()->after('area_id')->constrained('marcas')->restrictOnDelete();
        });

        foreach (DB::table('flujos')->whereNotNull('marca')->where('marca', '!=', '')->get(['id', 'marca']) as $f) {
            $marca = $this->marca($f->marca);
            DB::table('flujos')->where('id', $f->id)->update($marca
                ? ['marca_id' => $marca]
                : ['centro_costo_id' => $this->catalogo('centro_costo', $f->marca)]);
        }
        foreach (DB::table('dotacion')->get(['id', 'area', 'marca', 'observaciones']) as $d) {
            $marca = $d->marca ? $this->marca($d->marca) : null;
            DB::table('dotacion')->where('id', $d->id)->update([
                'area_id' => $this->catalogo('departamento', $d->area),
                'marca_id' => $marca,
                // Una marca escrita que no existe en la tabla de marcas no se pierde: queda anotada.
                'observaciones' => ($d->marca && ! $marca) ? trim(($d->observaciones ? $d->observaciones."\n" : '').'Marca registrada antes del cambio: '.$d->marca) : $d->observaciones,
            ]);
        }

        Schema::table('flujos', fn (Blueprint $t) => $t->dropColumn('marca'));
        Schema::table('dotacion', function (Blueprint $t) {
            $t->dropColumn(['area', 'marca']);
        });
        // El área es obligatoria en dotación: tras enlazar todo, se exige.
        Schema::table('dotacion', fn (Blueprint $t) => $t->foreignId('area_id')->nullable(false)->change());
    }

    public function down(): void
    {
        Schema::table('flujos', fn (Blueprint $t) => $t->string('marca')->nullable());
        Schema::table('dotacion', function (Blueprint $t) {
            $t->string('area')->nullable();
            $t->string('marca')->nullable();
        });
        foreach (DB::table('flujos')->get(['id', 'marca_id', 'centro_costo_id']) as $f) {
            $nombre = $f->marca_id ? DB::table('marcas')->where('id', $f->marca_id)->value('nombre')
                : ($f->centro_costo_id ? DB::table('catalogos')->where('id', $f->centro_costo_id)->value('nombre') : null);
            DB::table('flujos')->where('id', $f->id)->update(['marca' => $nombre]);
        }
        foreach (DB::table('dotacion')->get(['id', 'area_id', 'marca_id']) as $d) {
            DB::table('dotacion')->where('id', $d->id)->update([
                'area' => DB::table('catalogos')->where('id', $d->area_id)->value('nombre') ?? '',
                'marca' => $d->marca_id ? DB::table('marcas')->where('id', $d->marca_id)->value('nombre') : null,
            ]);
        }
        Schema::table('dotacion', function (Blueprint $t) {
            $t->dropConstrainedForeignId('area_id');
            $t->dropConstrainedForeignId('marca_id');
        });
        Schema::table('flujos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('marca_id');
            $t->dropConstrainedForeignId('centro_costo_id');
        });
        Schema::table('dotacion', fn (Blueprint $t) => $t->string('area')->nullable(false)->change());
    }

    private function marca(string $nombre): ?int
    {
        return DB::table('marcas')->whereRaw('LOWER(nombre) = ?', [mb_strtolower(trim($nombre))])->value('id');
    }

    private function catalogo(string $tipo, string $nombre): int
    {
        $nombre = trim($nombre) !== '' ? trim($nombre) : 'Sin área';
        $id = DB::table('catalogos')->where('tipo', $tipo)->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])->value('id');

        return $id ?? DB::table('catalogos')->insertGetId(['tipo' => $tipo, 'nombre' => $nombre, 'estado' => 'Registrado', 'created_at' => now(), 'updated_at' => now()]);
    }
};

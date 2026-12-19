<?php

use App\Models\Auditoria;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Bitácora encadenada: cada entrada guarda el hash de la anterior, así cualquier edición o borrado posterior se detecta. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auditoria', function (Blueprint $t) {
            $t->char('hash_previo', 64)->nullable();
            $t->char('hash', 64)->nullable()->unique();
        });

        // Las entradas que ya existían se encadenan en orden: la cadena arranca desde la primera.
        $previo = Auditoria::GENESIS;
        DB::table('auditoria')->orderBy('id')->chunkById(500, function ($filas) use (&$previo) {
            foreach ($filas as $f) {
                $hash = Auditoria::huella((array) $f, $previo);
                DB::table('auditoria')->where('id', $f->id)->update(['hash_previo' => $previo, 'hash' => $hash]);
                $previo = $hash;
            }
        });
    }

    public function down(): void
    {
        Schema::table('auditoria', fn (Blueprint $t) => $t->dropColumn(['hash_previo', 'hash']));
    }
};

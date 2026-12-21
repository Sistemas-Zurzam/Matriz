<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Planes de acción: avance declarado, comentarios y marca de que la actividad ya fue observada una vez (para distinguir «Subsanado»). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alertas', function (Blueprint $t) {
            $t->unsignedTinyInteger('avance')->default(0)->after('estado');
            $t->text('comentarios')->nullable()->after('avance');
            $t->boolean('observada')->default(false)->after('comentarios');
        });
    }

    public function down(): void
    {
        Schema::table('alertas', function (Blueprint $t) {
            $t->dropColumn(['avance', 'comentarios', 'observada']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vencimiento de licencias, socio que es otra empresa del grupo y empresas asignadas a cada usuario. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empresas', fn (Blueprint $t) => $t->date('licencias_vence')->nullable());
        Schema::table('socios', fn (Blueprint $t) => $t->foreignId('socio_empresa_id')->nullable()->constrained('empresas')->nullOnDelete());
        Schema::create('empresa_user', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('empresa_id')->constrained()->cascadeOnDelete();
            $t->primary(['user_id', 'empresa_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('empresa_user');
        Schema::table('socios', function (Blueprint $t) {
            $t->dropConstrainedForeignId('socio_empresa_id');
        });
        Schema::table('empresas', fn (Blueprint $t) => $t->dropColumn('licencias_vence'));
    }
};

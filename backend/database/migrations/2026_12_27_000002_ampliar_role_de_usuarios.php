<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** La clave de un perfil creado por el usuario puede pasar de 20 caracteres (p. ej. «jefatura_de_tesoreria»). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('role', 40)->default('tesoreria')->change());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('role', 20)->default('tesoreria')->change());
    }
};

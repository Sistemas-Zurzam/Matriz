<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            // gerencia: ve todo · tesoreria: Sharon · rrhh: Sra. Lourdes
            $t->string('role', 20)->default('tesoreria')->after('email'); // sin rol explícito: el de menor alcance, nunca gerencia
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};

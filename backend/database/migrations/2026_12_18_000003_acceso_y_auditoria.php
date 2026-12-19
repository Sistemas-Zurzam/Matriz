<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('activo')->default(true);
            $t->boolean('debe_cambiar_password')->default(false);
            $t->unsignedTinyInteger('intentos_fallidos')->default(0);
            $t->timestamp('bloqueado_hasta')->nullable();
            // Sube al desactivar, resetear o cambiar la clave: invalida todos los tokens emitidos antes.
            $t->unsignedInteger('token_version')->default(0);
        });

        // Bitácora: solo se inserta, nunca se modifica ni se borra (el modelo lo impide).
        Schema::create('auditoria', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('accion', 40)->index();
            $t->string('recurso', 40)->nullable()->index();
            $t->unsignedBigInteger('registro_id')->nullable();
            $t->json('detalle')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['activo', 'debe_cambiar_password', 'intentos_fallidos', 'bloqueado_hasta', 'token_version']));
    }
};

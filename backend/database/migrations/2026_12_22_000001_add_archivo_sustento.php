<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Archivo de sustento (PDF, imagen, Excel o Word) adjunto a cada registro; se guarda en disco privado. */
return new class extends Migration
{
    private array $tablas = ['empresas', 'socios', 'marcas', 'catalogos', 'bancos', 'deudas', 'cobros_pagos', 'flujos', 'transferencias_internas', 'dotacion', 'rh_obligaciones'];

    public function up(): void
    {
        foreach ($this->tablas as $tabla) {
            if (Schema::hasTable($tabla) && ! Schema::hasColumn($tabla, 'sustento_archivo')) {
                Schema::table($tabla, function (Blueprint $t) {
                    $t->string('sustento_archivo')->nullable();
                    $t->string('sustento_nombre')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tablas as $tabla) {
            if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'sustento_archivo')) {
                Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn(['sustento_archivo', 'sustento_nombre']));
            }
        }
    }
};
